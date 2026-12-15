"""Record the complexity budget of the framework and the Teams application.

The roadmap's complexity budget lists what an increase has to pay for: files per change,
public API size, concepts a developer must learn, dependencies, analysis and verification
time, and tokens read per task. This script measures what can be measured without a model
and prints one JSON document. Tokens read per task need model runs and are left null.
"""

import argparse
import difflib
import hashlib
import json
import os
from pathlib import Path
import platform
import re
import statistics
import subprocess
import sys
import tempfile
import time

from runner import ROOT, read
import teams

TASKS = ROOT / "tools/evals/tasks"
TEMPLATE = ROOT / "tools/evals/template"
SYMBOL = re.compile(r"\bShirakaba(?:\\[A-Z][A-Za-z0-9_]*)+")
AUTHORED = ("src", "tests", "bin", "public", "tools")
CONFIG = ("composer.json", "phpstan.neon", "phpunit.xml", "openapi.json")


def git(*args):
    return subprocess.run(
        ["git", *args], cwd=ROOT, text=True, capture_output=True, check=True
    ).stdout.strip()


def lines(text):
    return sum(1 for line in text.splitlines() if line.strip())


def external(requirements):
    return sorted(
        name
        for name in requirements
        if "/" in name and not name.startswith("shirakaba/")
    )


def framework():
    api = read(ROOT / "packages/docs/api.json")
    packages = {}
    for directory in sorted((ROOT / "packages").iterdir()):
        manifest = directory / "composer.json"
        if not manifest.is_file():
            continue
        sources = sorted((directory / "src").rglob("*.php"))
        name = directory.name
        public = [
            entry for entry in api.values() if entry["path"].startswith(name + "/src/")
        ]
        require = read(manifest).get("require", {})
        packages[name] = {
            "sourceFiles": len(sources),
            "sourceLines": sum(lines(path.read_text()) for path in sources),
            "internalFiles": sum("Internal" in path.parts for path in sources),
            "publicTypes": len(public),
            "publicMembers": sum(len(entry.get("signatures", [])) for entry in public),
            "shirakabaDependencies": sorted(
                n for n in require if n.startswith("shirakaba/")
            ),
            "externalDependencies": external(require),
        }
    kinds = {}
    for entry in api.values():
        kinds[entry["kind"]] = kinds.get(entry["kind"], 0) + 1
    return {
        "packages": len(packages),
        "sourceFiles": sum(p["sourceFiles"] for p in packages.values()),
        "sourceLines": sum(p["sourceLines"] for p in packages.values()),
        "publicTypes": len(api),
        "publicTypesByKind": dict(sorted(kinds.items())),
        "publicMembers": sum(p["publicMembers"] for p in packages.values()),
        "externalDependencies": sorted(
            {d for p in packages.values() for d in p["externalDependencies"]}
        ),
        "byPackage": packages,
    }


def application(source):
    files = {}
    for path in sorted(source.rglob("*")):
        relative = path.relative_to(source)
        if not path.is_file() or relative.parts[0] == "vendor":
            continue
        if relative.parts[0] in AUTHORED or relative.as_posix() in CONFIG:
            files[relative.as_posix()] = lines(path.read_text())
    symbols = set()
    for name in files:
        if name.endswith(".php") or name == "bin/app" or name.startswith("public/"):
            symbols.update(SYMBOL.findall((source / name).read_text()))
    code = {
        n: c for n, c in files.items() if n.split("/")[0] in ("src", "bin", "public")
    }
    return {
        "files": files,
        "applicationFiles": len(code),
        "applicationLines": sum(code.values()),
        "testFiles": sum(n.startswith("tests/") for n in files),
        "testLines": sum(c for n, c in files.items() if n.startswith("tests/")),
        "shirakabaSymbols": sorted(symbols),
    }


def dependencies(app):
    lock = read(app / "composer.lock")

    def split(packages):
        names = sorted(p["name"] for p in packages)
        return {
            "shirakaba": [n for n in names if n.startswith("shirakaba/")],
            "external": [n for n in names if not n.startswith("shirakaba/")],
        }

    return {
        "runtime": split(lock["packages"]),
        "development": split(lock["packages-dev"]),
    }


def timings(app, runs):
    php = subprocess.check_output(["php", "-r", "echo PHP_BINARY;"], text=True)

    def measure(*command):
        start = time.monotonic()
        subprocess.run(command, cwd=app, check=True, capture_output=True)
        return time.monotonic() - start

    def series(prepare, command):
        values = []
        for _ in range(runs):
            if prepare:
                subprocess.run(prepare, cwd=app, check=True, capture_output=True)
            values.append(round(measure(*command), 3))
        return {
            "seconds": values,
            "median": round(statistics.median(values), 3),
            "min": min(values),
            "max": max(values),
        }

    phpstan = [
        php,
        "vendor/bin/phpstan",
        "analyse",
        "--no-progress",
        "--memory-limit=1G",
    ]
    clear = [php, "vendor/bin/phpstan", "clear-result-cache"]
    subprocess.run([php, "bin/app", "setup"], cwd=app, check=True, capture_output=True)
    # The first analysis compiles PHPStan's container; "cold" means an empty result cache.
    subprocess.run(phpstan, cwd=app, check=True, capture_output=True)
    return {
        "runs": runs,
        "phpstanCold": series(clear, phpstan),
        "phpstanWarm": series(None, phpstan),
        "verifyCold": series(clear, [php, "bin/app", "verify"]),
        "verifyWarm": series(None, [php, "bin/app", "verify"]),
    }


def changes():
    results = {}
    for task in sorted(TASKS.iterdir()):
        solution = task / "solution"
        meta = read(task / "task.json")
        touched = {}
        for path in sorted(solution.rglob("*")):
            if not path.is_file():
                continue
            relative = path.relative_to(solution)
            base = next(
                (
                    candidate
                    for candidate in (task / "overlay" / relative, TEMPLATE / relative)
                    if candidate.is_file()
                ),
                None,
            )
            old = base.read_text().splitlines() if base else []
            new = path.read_text().splitlines()
            diff = list(difflib.unified_diff(old, new, lineterm="", n=0))
            changed = [
                l
                for l in diff
                if l[1:].strip() and not l.startswith(("+++", "---", "@@"))
            ]
            touched[relative.as_posix()] = {
                "new": base is None,
                "added": sum(l.startswith("+") for l in changed),
                "removed": sum(l.startswith("-") for l in changed),
            }
        results[task.name] = {
            "level": meta["level"],
            "filesTouched": len(touched),
            "filesCreated": sum(f["new"] for f in touched.values()),
            "linesAdded": sum(f["added"] for f in touched.values()),
            "linesRemoved": sum(f["removed"] for f in touched.values()),
            "files": touched,
        }
    return results


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--runs", type=int, default=5)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as folder:
        # Composer writes progress to standard output; keep it out of the JSON.
        sys.stdout.flush()
        saved = os.dup(1)
        os.dup2(2, 1)
        try:
            app = teams.install(Path(folder))
        finally:
            os.dup2(saved, 1)
            os.close(saved)
        installed = dependencies(app)
        measured = timings(app, args.runs)
    result = {
        "commit": git("rev-parse", "HEAD"),
        "dirty": bool(git("status", "--porcelain")),
        "php": subprocess.check_output(["php", "-r", "echo PHP_VERSION;"], text=True),
        "machine": {
            "system": platform.system(),
            "release": platform.release(),
            "architecture": platform.machine(),
            "cpus": os.cpu_count(),
        },
        "sha256": {
            str(p.relative_to(ROOT)): hashlib.sha256(p.read_bytes()).hexdigest()
            for p in (
                ROOT / "tools/evals/complexity.py",
                ROOT / "packages/docs/api.json",
                ROOT / "composer.lock",
            )
        },
        "framework": framework(),
        "teams": application(ROOT / "templates/teams")
        | {"dependencies": installed, "timings": measured},
        "changes": changes(),
        "tokensPerTask": None,
    }
    print(json.dumps(result, indent=2))


if __name__ == "__main__":
    main()
