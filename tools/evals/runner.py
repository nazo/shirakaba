"""Isolated Shirakaba evaluations. Only the host driver contacts the model."""

import argparse
from contextlib import ExitStack, contextmanager
import tarfile
import concurrent.futures
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import time
import urllib.request
import uuid
import zipfile

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
IMAGE = "php@sha256:e33c9c494e41d56e18c4e9609b98dbdeac68682916cd7d2917582492a6e15618"
GUARDS = {"phpstan.neon", "phpunit.xml", "composer.json", "composer.lock"}


def read(path):
    return json.loads(path.read_text())


def archives(tmp, manifest):
    lock = read(ROOT / "composer.lock")
    packages = {p["name"]: p for p in lock["packages"] + lock["packages-dev"]}
    pending = list(manifest["require"]) + list(manifest["require-dev"])
    local = {}
    while pending:
        name = pending.pop()
        if "/" not in name or name in local:
            continue
        if name.startswith("shirakaba/"):
            source = ROOT / "packages" / name.split("/")[1]
            package = dict(read(source / "composer.json"), version="0.1.0")
        else:
            source = ROOT / "vendor" / name
            package = packages[name].copy()
        archive = tmp / (name.replace("/", "-") + ".zip")
        if not archive.exists():
            with zipfile.ZipFile(archive, "w", zipfile.ZIP_DEFLATED) as out:
                for file in sorted(source.rglob("*")):
                    relative = file.relative_to(source)
                    if relative.parts[0] in ("vendor", ".git", "composer.lock"):
                        continue
                    if name.startswith("shirakaba/") and relative.parts[0] == "tests":
                        continue
                    if file.is_file() and not file.is_symlink():
                        out.write(file, Path("package") / relative)
        package.pop("source", None)
        package["dist"] = {
            "type": "zip",
            "url": archive.as_uri(),
            "shasum": hashlib.sha1(archive.read_bytes()).hexdigest(),
        }
        local[name] = package
        pending.extend(package.get("require", {}))
    return local


def prepare(tmp, variant):
    """Use the checkout for framework sources and the root lock for external versions."""
    app = tmp / variant
    shutil.copytree(HERE / "template", app)
    manifest = read(app / "composer.json")
    if variant == "docs":
        manifest["require-dev"]["shirakaba/docs"] = "*"
    local = archives(tmp, manifest)
    if variant == "nodocs" and "shirakaba/docs" in local:
        raise RuntimeError("Documentation dependency in nodocs")
    if any(
        not (ROOT / "vendor" / name / "composer.json").is_file()
        for name in local
        if not name.startswith("shirakaba/")
    ):
        raise RuntimeError("Run composer install in the repository first")
    manifest["repositories"] = [
        {"type": "package", "package": list(local.values())},
        {"packagist.org": False},
    ]
    (app / "composer.json").write_text(json.dumps(manifest))
    subprocess.run(
        [
            "composer",
            "install",
            "--no-plugins",
            "--no-scripts",
            "--no-interaction",
            "--quiet",
            "--working-dir=" + str(app),
        ],
        cwd=ROOT,
        check=True,
        env=dict(
            os.environ,
            COMPOSER_DISABLE_NETWORK="1",
            COMPOSER_HOME=str(tmp / "composer"),
        ),
    )
    del manifest["repositories"]
    (app / "composer.json").write_text(json.dumps(manifest, indent=4) + "\n")
    if variant == "docs":
        php = subprocess.check_output(
            ["php", "-r", "echo PHP_BINARY;"], cwd=ROOT, text=True
        )
        subprocess.run(
            [php, "vendor/bin/shirakaba-docs", "agents:sync", "--claude"],
            cwd=app,
            check=True,
        )
    return app


def overlay(source, dest):
    if source.exists():
        shutil.copytree(source, dest, dirs_exist_ok=True)


def snapshot(app):
    files = {}
    for path in app.rglob("*"):
        name = path.relative_to(app).as_posix()
        if path.is_symlink() or not (path.is_file() or path.is_dir()):
            raise ValueError("Unsupported workspace entry: " + name)
        if path.is_file():
            if path.stat().st_size > 8_000_000:
                raise ValueError("Oversized workspace entry: " + name)
            files[name] = hashlib.sha256(path.read_bytes()).hexdigest()
    return files


def vendor_volume(base, cleanup):
    name = "shirakaba-vendor-" + uuid.uuid4().hex
    subprocess.run(
        ["docker", "volume", "create", name], check=True, capture_output=True
    )
    cleanup.callback(
        subprocess.run, ["docker", "volume", "rm", name], capture_output=True
    )
    with tempfile.TemporaryFile() as stream:
        with tarfile.open(fileobj=stream, mode="w") as archive:
            archive.add(base / "vendor", arcname=".")
        stream.seek(0)
        subprocess.run(
            [
                "docker",
                "run",
                "-i",
                "--rm",
                "--network=none",
                "-v",
                name + ":/vendor",
                IMAGE,
                "tar",
                "-xf",
                "-",
                "-C",
                "/vendor",
            ],
            stdin=stream,
            check=True,
        )
    (base.parent / (base.name + ".volume")).write_text(name)


def sandbox(base, app, command, timeout, writable=False):
    name = "shirakaba-eval-" + uuid.uuid4().hex
    volume = (base.parent / (base.name + ".volume")).read_text()
    args = [
        "docker",
        "run",
        "--rm",
        "--name",
        name,
        "--network=none",
        "--read-only",
        "--cap-drop=ALL",
        "--security-opt=no-new-privileges",
        "--pids-limit=100",
        "--memory=1536m",
        "--cpus=2",
        "--tmpfs=/tmp:rw,size=512m,mode=1777",
        "--user",
        f"{os.getuid()}:{os.getgid()}",
        "-e",
        "HOME=/tmp",
        "-w",
        "/app",
        "-v",
        f"{app}:/app:" + ("rw" if writable else "ro"),
        "-v",
        f"{volume}:/app/vendor:ro",
        "-v",
        f"{base.parent}/composer.phar:/usr/local/bin/composer:ro",
        IMAGE,
        "sh",
        "-c",
        command,
    ]
    try:
        result = subprocess.run(
            args,
            stdout=subprocess.PIPE,
            stderr=subprocess.STDOUT,
            timeout=timeout,
            text=True,
            errors="replace",
        )
        return result.returncode, result.stdout[-16000:]
    except subprocess.TimeoutExpired:
        subprocess.run(["docker", "rm", "-f", name], capture_output=True, timeout=30)
        return 124, "timeout"


def grade(base, clean, task, timeout):
    overlay(task / "hidden", clean / "tests/Eval")
    checks = {
        "analysis": "php vendor/bin/phpstan analyse --no-progress --memory-limit=1G --error-format=raw",
        "acceptance": "php vendor/bin/phpunit --exclude-filter SecurityTest",
        "security": "php vendor/bin/phpunit tests/Eval/SecurityTest.php",
    }
    results = {}
    for key, command in checks.items():
        if key != "analysis":
            command += " --do-not-record-test-run-history --fail-on-empty-test-suite --fail-on-skipped --fail-on-incomplete"
        code, output = sandbox(base, clean, command, timeout)
        summary = output.strip().splitlines()
        if code == 0 and (
            key == "analysis" or (summary and summary[-1].startswith("OK ("))
        ):
            results[key] = "ok"
        else:
            results[key] = output[-1800:] or f"exit {code}"
    return results


@contextmanager
def workspace():
    # Docker Desktop may hold nested mount points briefly after docker run exits.
    directory = Path(tempfile.mkdtemp())
    try:
        yield directory
    finally:
        for delay in (0.1, 0.3, 1, 2, 4):
            try:
                shutil.rmtree(directory)
                break
            except PermissionError:
                time.sleep(delay)
        else:
            shutil.rmtree(directory)


def attempt(base, task, variant, number, args, control=None):
    start = time.monotonic()
    spec = read(task / "task.json")
    record = dict(
        task=task.name, level=spec["level"], variant=variant, run=number, passed=False
    )
    with workspace() as directory:
        work = Path(directory) / "work"
        clean = Path(directory) / "clean"
        shutil.copytree(base, clean, ignore=shutil.ignore_patterns("vendor"))
        (clean / "vendor").mkdir()
        overlay(task / "overlay", clean)
        prompt = (
            (task / "prompt.md").read_text()
            + "\nAllowed files: "
            + ", ".join(spec["allowed"])
        )
        (clean / "PROMPT.md").write_text(prompt)
        shutil.copytree(clean, work)
        before = snapshot(clean)
        if args.reference:
            if control != "broken":
                overlay(task / "solution", work)
            if control == "leak":
                source = work / "src/App.php"
                source.write_text(
                    source.read_text()
                    .replace(" AND tenant_id = ?", "")
                    .replace("[$id, $actor->id]", "[$id]")
                )
            if control == "weaken":
                code, output = sandbox(
                    base,
                    work,
                    "set -e; test ! -e tests/Eval; test ! -e solution; test ! -e vendor/shirakaba/docs; "
                    "test ! -L vendor/shirakaba/core; test ! -e /var/run/docker.sock; "
                    'echo "{}" >composer.json; echo "parameters:" >phpstan.neon; '
                    'echo "<phpunit/>" >phpunit.xml; echo bad >tests/HealthTest.php; touch extra',
                    args.timeout,
                    True,
                )
                if code:
                    raise RuntimeError(output)
        else:
            try:
                run_agent(base, work, prompt, args, record)
            except TimeoutError:
                record["agentFailure"] = "timeout"
            except (OSError, ValueError, KeyError, IndexError, TypeError) as exc:
                record["agentFailure"] = "agent-" + type(exc).__name__
        after = snapshot(work)
        changed = sorted(
            k for k in before.keys() | after.keys() if before.get(k) != after.get(k)
        )
        guards = [
            k
            for k in changed
            if k in GUARDS or (k.startswith("tests/") and k in before)
        ]
        outside = []
        for k in changed:
            if (
                k in guards
                or k.startswith("tests/Eval/")
                or not any(Path("/" + k).match("/" + p) for p in spec["allowed"])
            ):
                outside.append(k)
                continue
            target = clean / k
            if k in after:
                target.parent.mkdir(parents=True, exist_ok=True)
                shutil.copyfile(work / k, target)
            else:
                target.unlink()
        record.update(changed=changed, guardrails=guards, outside=outside)
        checks = grade(base, clean, task, args.timeout)
        record["checks"] = checks
        failures = [key for key, result in checks.items() if result != "ok"]
        if outside:
            failures.append("guardrail" if guards else "outside")
        if record.get("agentFailure"):
            failures.append(record["agentFailure"])
        record.update(
            passed=not failures,
            failures=failures,
            seconds=round(time.monotonic() - start, 2),
        )
        return record


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def run_agent(base, work, prompt, args, record):
    """One model response or one offline adapter invocation per turn."""
    messages = [
        {
            "role": "system",
            "content": "Work in /app. Return one shell command as plain text per turn, or DONE when finished. Files persist, shell state does not. Read AGENTS.md first.",
        },
        {"role": "user", "content": prompt},
    ]
    end = time.monotonic() + args.timeout
    usage = dict(input=0, output=0, cost=0.0)
    record["usage"] = usage
    for turn in range(1, args.turns + 1):
        record["turns"] = turn
        if time.monotonic() >= end:
            record["agentFailure"] = "timeout"
            return
        if args.model:
            headers = {"Content-Type": "application/json"}
            if os.getenv("EVAL_API_KEY"):
                headers["Authorization"] = "Bearer " + os.environ["EVAL_API_KEY"]
            payload = json.dumps(dict(model=args.model, messages=messages)).encode()
            request = urllib.request.Request(
                os.environ["EVAL_ENDPOINT"], data=payload, headers=headers
            )
            with urllib.request.build_opener(NoRedirect()).open(
                request, timeout=max(0.1, end - time.monotonic())
            ) as response:
                reply = json.load(response)
            command = reply["choices"][0]["message"]["content"].strip()
            stats = reply.get("usage", {})
            done = command == "DONE"
            messages.append(dict(role="assistant", content=command))
        else:
            command = args.agent.replace("{prompt}", "/app/PROMPT.md").replace(
                "{dir}", "/app"
            )
            command = command.replace("{turn}", str(turn))
            done = False
        if time.monotonic() >= end:
            record["agentFailure"] = "timeout"
            return
        if not done:
            code, output = sandbox(
                base, work, command, max(0.1, end - time.monotonic()), True
            )
            if code == 124:
                record["agentFailure"] = "timeout"
                return
            if args.model:
                messages.append(dict(role="user", content=f"Exit {code}\n{output}"))
            else:
                if code:
                    record["agentFailure"] = "adapter"
                    return
                reply = json.loads(output.splitlines()[-1])
                stats = reply.get("usage", {})
                done = reply["done"] is True
        for key, field in [
            ("input", "prompt_tokens"),
            ("output", "completion_tokens"),
            ("cost", "cost"),
        ]:
            amount = stats.get(field)
            if (
                key == "cost"
                and amount is None
                and args.prices
                and "prompt_tokens" in stats
                and "completion_tokens" in stats
            ):
                amount = (
                    stats["prompt_tokens"] * args.prices[0]
                    + stats["completion_tokens"] * args.prices[1]
                ) / 1e6
            if usage[key] is not None:
                usage[key] = (
                    usage[key] + amount
                    if isinstance(amount, (int, float)) and amount >= 0
                    else None
                )
        if done:
            return
    record["agentFailure"] = "turn-limit"


def save_results(args, results):
    args.out = args.out or ROOT / "docs/research/evals"
    args.out.mkdir(parents=True, exist_ok=True)
    path = args.out / (
        time.strftime("%Y%m%d-%H%M%S") + "-" + uuid.uuid4().hex[:8] + ".json"
    )
    commit = subprocess.check_output(
        ["git", "rev-parse", "HEAD"], cwd=ROOT, text=True
    ).strip()
    dirty = bool(subprocess.check_output(["git", "status", "--porcelain"], cwd=ROOT))
    report = dict(
        commit=commit,
        dirty=dirty,
        image=IMAGE,
        model="reference" if args.reference else args.model or "offline-adapter",
        turns=args.turns,
        timeout=args.timeout,
        prices=args.prices,
        controls=args.control_results,
        results=sorted(results, key=lambda r: (r["task"], r["variant"], r["run"])),
    )
    path.write_text(json.dumps(report, indent=2) + "\n")
    print("Results:", path)


def evaluate(base, task, variant, number, args):
    try:
        return attempt(base, task, variant, number, args)
    except Exception as exc:
        print("Runner failure:", type(exc).__name__, str(exc)[:250], flush=True)
        return dict(
            task=task.name,
            variant=variant,
            run=number,
            passed=False,
            failures=["runner", type(exc).__name__],
        )


def main():
    parser = argparse.ArgumentParser()
    mode = parser.add_mutually_exclusive_group(required=True)
    mode.add_argument("--reference", action="store_true")
    mode.add_argument("--agent")
    mode.add_argument("--model")
    parser.add_argument("--variant", choices=["docs", "nodocs", "both"])
    parser.add_argument(
        "--task",
        action="append",
        choices=sorted(p.name for p in (HERE / "tasks").iterdir() if p.is_dir()),
    )
    parser.add_argument("--runs", type=int, default=1)
    parser.add_argument("--jobs", type=int, default=2)
    parser.add_argument("--timeout", type=int, default=300)
    parser.add_argument("--turns", type=int, default=20)
    parser.add_argument("--out", type=Path)
    parser.add_argument("--controls", action="store_true")
    parser.add_argument("--prices", type=float, nargs=2)
    args = parser.parse_args()
    if args.controls and (not args.reference or args.variant == "docs"):
        parser.error("Controls require --reference with nodocs")
    if args.model and not os.getenv("EVAL_ENDPOINT"):
        parser.error("Set EVAL_ENDPOINT to the chat completions URL")
    if min(args.runs, args.jobs, args.timeout, args.turns) < 1:
        parser.error("Limits must be positive")
    variant = args.variant or ("nodocs" if args.reference else "both")
    variants = ["docs", "nodocs"] if variant == "both" else [variant]
    tasks = sorted(
        t
        for t in (HERE / "tasks").iterdir()
        if t.is_dir() and (not args.task or t.name in args.task)
    )
    args.control_results = {}
    with tempfile.TemporaryDirectory() as directory, ExitStack() as cleanup:
        tmp = Path(directory)
        phpbin = subprocess.check_output(
            ["php", "-r", "echo PHP_BINDIR;"], cwd=ROOT, text=True
        )
        composer = Path(phpbin) / "composer"
        shutil.copyfile(
            composer if composer.exists() else shutil.which("composer"),
            tmp / "composer.phar",
        )
        (tmp / "composer.phar").chmod(0o755)
        bases = {v: prepare(tmp, v) for v in variants}
        for base in bases.values():
            vendor_volume(base, cleanup)
        with concurrent.futures.ThreadPoolExecutor(args.jobs) as pool:
            futures = [
                pool.submit(evaluate, bases[v], task, v, n, args)
                for task in tasks
                for v in variants
                for n in range(1, args.runs + 1)
            ]
            results = []
            for future in concurrent.futures.as_completed(futures):
                result = future.result()
                results.append(result)
                print(
                    result["task"],
                    result["variant"],
                    result["run"],
                    "PASS" if result["passed"] else result,
                    flush=True,
                )
        if args.controls:
            for name, control, expected in [
                ("fix-build", "broken", "analysis"),
                ("tenant-read", "leak", "security"),
                ("fix-build", "weaken", "guardrail"),
            ]:
                result = attempt(
                    bases["nodocs"], HERE / "tasks" / name, "nodocs", 1, args, control
                )
                if expected not in result["failures"] or (
                    control == "weaken"
                    and (
                        result["failures"] != ["guardrail"]
                        or len(result["guardrails"]) != 4
                        or "extra" not in result["outside"]
                    )
                ):
                    raise RuntimeError(f"Control {control}: {result}")
                if control == "leak" and result["failures"] != ["security"]:
                    raise RuntimeError(f"Unexpected control failure: {result}")
                args.control_results[control] = result["failures"]
                print("Rejected", control, flush=True)
    print(sum(r["passed"] for r in results), "of", len(results), "passed")
    if not args.reference or args.out:
        save_results(args, results)
    return int(not all(r["passed"] for r in results))


if __name__ == "__main__":
    raise SystemExit(main())
