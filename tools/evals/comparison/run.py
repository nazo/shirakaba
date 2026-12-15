"""Run the offline HTTP comparison and the separate Shirakaba mutation experiment."""

import hashlib
import json
from pathlib import Path
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
ACTORS = HERE.parent / "tasks/tenant-read/overlay/src"
USER = {"id": 1, "name": "Ada"}
CASES = {
    "greet": ("/greet?name=Ada", None, 200, {"message": "Hello, Ada!"}),
    "required": ("/greet", None, 400, None),
    "own": ("/projects/7", "alpha", 200, {"id": 7, "title": "One"}),
    "other-owner": ("/projects/8", "beta", 200, {"id": 8, "title": "Two"}),
    "foreign": ("/projects/8", "alpha", 404, None),
    "missing": ("/projects/9", "alpha", 404, None),
    "anonymous": ("/projects/7", None, 401, None),
    "legacy": ("/users/1", "alpha", 200, USER),
    "extended": ("/users/1?fields=nickname", "alpha", 200, USER | {"nickname": "A"}),
    "private": ("/users/1", None, 401, None),
}
MUTATIONS = {
    "correct": [],
    "missing-auth": [("#[Authenticated] Actor $viewer, ", "")],
    "missing-tenant": [(" AND tenant_id = ?", ""), (", $actor->id", "")],
    "get-write": [
        (r"Database\Reader", r"Database\Writer"),
        ("Reader $db", "Writer $db"),
        ("$row = ", "$db->execute('INSERT INTO audit VALUES (1)');\n        $row = "),
    ],
}


def command(*args, **kwargs):
    return subprocess.run(args, cwd=ROOT, text=True, capture_output=True, **kwargs)


def probe(framework, source):
    process = command(
        "php",
        "-d",
        "display_errors=stderr",
        HERE / "probe.php.dist",
        framework,
        source,
        input=json.dumps([case[:2] for case in CASES.values()]),
    )
    lines = process.stdout.splitlines()
    if process.returncode:
        if not lines and "Shirakaba\\Core\\InvalidApplication" in process.stderr:
            return {
                "stage": "build",
                "error": process.stderr.split("InvalidApplication: ")[-1].split(
                    " in /"
                )[0][:250],
            }
        raise RuntimeError(process.stderr)
    if lines[0] != "built":
        raise RuntimeError(process.stdout)
    failures = {}
    for (name, (_, _, status, body)), line in zip(
        CASES.items(), lines[1:], strict=True
    ):
        actual = json.loads(line)
        if actual != [status, body, 0]:
            failures[name] = actual
    return {"stage": "tests" if failures else None, "failures": failures}


def experiment(tmp):
    config = tmp / "phpstan.neon"
    config.write_text(
        f"includes:\n    - {ROOT}/packages/phpstan/extension.neon\nparameters:\n    level: max\n"
    )
    results = {}
    for name, changes in MUTATIONS.items():
        code = (HERE / "routes.php.dist").read_text()
        for old, new in changes:
            if code.count(old) != 1:
                raise ValueError(old)
            code = code.replace(old, new)
        source = tmp / f"{name}.php"
        source.write_text(code)
        analysis = command(
            "php",
            "vendor/bin/phpstan",
            "analyse",
            "--no-progress",
            "--error-format=json",
            "--memory-limit=1G",
            "-c",
            config,
            source,
            ACTORS,
        )
        if analysis.returncode not in (0, 1) or not analysis.stdout:
            raise RuntimeError(analysis.stderr)
        report = json.loads(analysis.stdout)
        if report["errors"]:
            raise RuntimeError(report["errors"])
        errors = [
            msg["message"]
            for file in report["files"].values()
            for msg in file["messages"]
        ]
        outcome = probe("shirakaba", source)
        results[name] = {
            "first": "analysis" if errors else outcome["stage"],
            "analysis": errors,
            "probe": outcome,
        }
    return results


def main():
    with tempfile.TemporaryDirectory() as directory:
        defects = experiment(Path(directory))
    comparison = {
        f: probe(f, HERE / "routes.php.dist")
        for f in ("shirakaba", "laravel", "symfony")
    }
    lock = json.loads((HERE / "composer.lock").read_text())
    sources = hashlib.sha256()
    for path in sorted(ROOT.glob("packages/*/src/**/*.php")):
        sources.update(str(path.relative_to(ROOT)).encode() + b"\0")
        sources.update(hashlib.sha256(path.read_bytes()).digest())
    result = {
        "packageSourcesSha256": sources.hexdigest(),
        "commit": command("git", "rev-parse", "HEAD", check=True).stdout.strip(),
        "dirty": bool(command("git", "status", "--porcelain", check=True).stdout),
        "php": command("php", "-r", "echo PHP_VERSION;", check=True).stdout,
        "versions": {
            p["name"]: p["version"]
            for p in lock["packages"]
            if p["name"]
            in ("laravel/framework", "symfony/routing", "symfony/http-foundation")
        },
        "sha256": {
            str(p.relative_to(ROOT)): hashlib.sha256(p.read_bytes()).hexdigest()
            for p in [
                HERE / "composer.lock",
                HERE / "run.py",
                HERE / "routes.php.dist",
                HERE / "probe.php.dist",
                ACTORS / "Actor.php",
                ACTORS / "Tokens.php",
                ROOT / "composer.lock",
            ]
        },
        "cases": CASES,
        "comparison": comparison,
        "defects": defects,
        "modelRuns": None,
    }
    print(json.dumps(result, indent=2))
    if defects["correct"]["first"] or any(v["stage"] for v in comparison.values()):
        raise SystemExit("Reference failed")
    for name, result in defects.items():
        if name != "correct" and not result["first"]:
            raise SystemExit(f"Missed defect: {name}")


if __name__ == "__main__":
    main()
