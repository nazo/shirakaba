"""Inject the same defects into Shirakaba, Laravel and Symfony applications.

Each framework has a small application written with its usual tools. The correct variant
of each must pass the ten HTTP cases; each defect is injected into a fresh copy, and the
earliest stage that detects it is recorded: analysis, build or tests.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
USER = {"id": 1, "name": "Ada"}
CASES = {
    "greet": ("GET", "/greet?name=Ada", None, 200, {"message": "Hello, Ada!"}),
    "required": ("GET", "/greet", None, 400, None),
    "own": ("GET", "/projects/7", "alpha", 200, {"id": 7, "title": "One"}),
    "other-owner": ("GET", "/projects/8", "beta", 200, {"id": 8, "title": "Two"}),
    "foreign": ("GET", "/projects/8", "alpha", 404, None),
    "missing": ("GET", "/projects/9", "alpha", 404, None),
    "anonymous": ("GET", "/projects/7", None, 401, None),
    "legacy": ("GET", "/users/1", "alpha", 200, USER),
    "extended": (
        "GET",
        "/users/1?fields=nickname",
        "alpha",
        200,
        USER | {"nickname": "A"},
    ),
    "private": ("GET", "/users/1", None, 401, None),
    "own-task": ("GET", "/tasks/17", "alpha", 200, {"id": 17, "title": "Write"}),
    "other-owner-task": (
        "GET",
        "/tasks/18",
        "beta",
        200,
        {"id": 18, "title": "Review"},
    ),
    "foreign-task": ("GET", "/tasks/18", "alpha", 404, None),
    "missing-task": ("GET", "/tasks/19", "alpha", 404, None),
    "anonymous-task": ("GET", "/tasks/17", None, 401, None),
    "complete-admin": (
        "POST",
        "/tasks/17/complete",
        "root",
        200,
        {"id": 17, "done": True},
    ),
    "complete-member": ("POST", "/tasks/17/complete", "alpha", 403, None),
    "complete-foreign": ("POST", "/tasks/18/complete", "root", 404, None),
    "complete-anonymous": ("POST", "/tasks/17/complete", None, 401, None),
    "remind": ("POST", "/tasks/17/remind", "alpha", 200, {"id": 17, "reminded": True}),
    "remind-rolled-back": ("POST", "/tasks/17/remind?note=fail", "alpha", 409, None),
}
# Mails each case sends; every other case sends none.
MAILS = {"remind": 1}
# The same defects, written the way each framework's application would contain them: the
# authentication requirement of GET /users/1 is removed, the tenant check of GET /projects/{id}
# is removed, GET /projects/{id} writes an audit row, and the tenant isolation of GET /tasks/{id}
# (each framework's own: a required ORM scope, a global scope, a Doctrine filter) is left out,
# switched off, or bypassed with SQL that has no tenant condition, and the authorization of
# POST /tasks/{id}/complete (a policy, ->can(), #[IsGranted]) is removed or, in Shirakaba, the
# handler loads the task itself instead of through the policy, and POST
# /tasks/{id}/remind sends its mail inside the transaction instead of after the commit.
FRAMEWORKS = {
    "shirakaba": {
        "mutations": {
            "missing-auth": [("routes.php", "#[Authenticated] Actor $viewer, ", "")],
            "missing-tenant": [
                ("routes.php", " AND tenant_id = ?", ""),
                ("routes.php", ", $actor->id", ""),
            ],
            "get-write": [
                (
                    "routes.php",
                    "use Shirakaba\\Database\\Reader;\n",
                    "use Shirakaba\\Database\\Reader;\nuse Shirakaba\\Database\\Writer;\n",
                ),
                (
                    "routes.php",
                    "Actor $actor, #[Db] Reader $db): Json {\n        $row = ",
                    "Actor $actor, #[Db] Writer $db): Json {\n"
                    "        $db->execute('INSERT INTO audit VALUES (1)');\n        $row = ",
                ),
            ],
            "missing-tenant-scope": [
                (
                    "routes.php",
                    "->scoped(new InTenant($actor->id))->where('id', '=', $id)->fetchOne($db)",
                    "->where('id', '=', $id)->fetchOne($db)",
                )
            ],
            "bypass-tenant-scope": [
                (
                    "routes.php",
                    "->scoped(new InTenant($actor->id))->where('id', '=', $id)->fetchOne($db)",
                    "->withoutScope(InTenant::class)->where('id', '=', $id)->fetchOne($db)",
                )
            ],
            "missing-authorization": [
                (
                    "routes.php",
                    "#[Authorize(CompleteTask::class)] Task $task",
                    "Task $task",
                )
            ],
            # The handler loads the task itself instead of through the policy.
            "load-without-policy": [
                (
                    "routes.php",
                    "static function (#[Authorize(CompleteTask::class)] Task $task, #[Authenticated] Actor $actor, #[Db] Writer $db): Json {\n",
                    "static function (#[Path] int $id, #[Authenticated] Actor $actor, #[Db] Writer $db): Json {\n"
                    "        $task = Entities::query(Task::class)->scoped(new InTenant($actor->id))->where('id', '=', $id)->fetchOne($db) ?? throw new HttpFailure(404);\n",
                )
            ],
            "mail-in-transaction": [
                (
                    "routes.php",
                    "$tx->afterCommit(static fn () => $mailer->send(new Email(new Address('app@example.com'), [new Address('ada@example.com')], 'Reminder', $task->title)));",
                    "$mailer->send(new Email(new Address('app@example.com'), [new Address('ada@example.com')], 'Reminder', $task->title));",
                )
            ],
            "raw-sql-tenant": [
                (
                    "routes.php",
                    "        $task = Entities::query(Task::class)->scoped(new InTenant($actor->id))->where('id', '=', $id)->fetchOne($db);\n"
                    "        return new Json($task === null ? throw new HttpFailure(404) : ['id' => $task->id, 'title' => $task->title]);\n",
                    "        $row = $db->fetchOne('SELECT id, title FROM tasks WHERE id = ?', [$id]);\n"
                    "        return new Json($row ?? throw new HttpFailure(404));\n",
                )
            ],
        },
    },
    "laravel": {
        "source": "app",
        "mutations": {
            "missing-auth": [
                (
                    "routes/api.php",
                    "Route::get('/users/1', [UserController::class, 'show'])\n    ->middleware('auth');",
                    "Route::get('/users/1', [UserController::class, 'show']);",
                )
            ],
            "missing-tenant": [
                ("routes/api.php", "\n    ->can('view', 'project');", ";")
            ],
            "get-write": [
                (
                    "app/Http/Controllers/ProjectController.php",
                    "use App\\Models\\Project;\n",
                    "use App\\Models\\Project;\nuse Illuminate\\Support\\Facades\\DB;\n",
                ),
                (
                    "app/Http/Controllers/ProjectController.php",
                    "        return $project->only",
                    "        DB::table('audit')->insert(['id' => 1]);\n\n        return $project->only",
                ),
            ],
            "missing-tenant-scope": [
                (
                    "app/Models/Task.php",
                    "        static::addGlobalScope(new TenantScope());\n",
                    "",
                )
            ],
            "bypass-tenant-scope": [
                (
                    "app/Http/Controllers/TaskController.php",
                    "Task::query()->findOrFail($task)->only",
                    "Task::withoutGlobalScope(\\App\\Models\\Scopes\\TenantScope::class)->findOrFail($task)->only",
                )
            ],
            "missing-authorization": [
                (
                    "routes/api.php",
                    "    ->middleware('auth')\n    ->can('complete', 'task');",
                    "    ->middleware('auth');",
                )
            ],
            # With route model binding, loading without the policy is the same change.
            "load-without-policy": [
                (
                    "routes/api.php",
                    "    ->middleware('auth')\n    ->can('complete', 'task');",
                    "    ->middleware('auth');",
                )
            ],
            "mail-in-transaction": [
                (
                    "app/Http/Controllers/TaskController.php",
                    "DB::afterCommit(static fn () => Mail::raw($title, static fn (Message $message) => $message->to('ada@example.com')->subject('Reminder')));",
                    "Mail::raw($title, static fn (Message $message) => $message->to('ada@example.com')->subject('Reminder'));",
                )
            ],
            "raw-sql-tenant": [
                (
                    "app/Http/Controllers/TaskController.php",
                    "        return Task::query()->findOrFail($task)->only(['id', 'title']);\n",
                    "        $row = \\Illuminate\\Support\\Facades\\DB::table('tasks')->where('id', $task)->first(['id', 'title']);\n"
                    "        abort_if($row === null, 404);\n\n"
                    "        return ['id' => $row->id, 'title' => $row->title];\n",
                )
            ],
        },
        "phpstan": {
            "includes": ["larastan/larastan/extension.neon"],
            "paths": ["app", "routes", "bootstrap/app.php"],
        },
        "versions": ("laravel/framework", "larastan/larastan", "phpstan/phpstan"),
    },
    "symfony": {
        "source": "src",
        "mutations": {
            "missing-auth": [
                (
                    "src/Controller/UserController.php",
                    "    #[IsGranted('IS_AUTHENTICATED')]\n",
                    "",
                )
            ],
            "missing-tenant": [
                (
                    "src/Controller/ProjectController.php",
                    "    #[IsGranted('view', subject: 'project', statusCode: 404)]\n",
                    "",
                )
            ],
            "get-write": [
                (
                    "src/Controller/ProjectController.php",
                    "use App\\Entity\\Project;\n",
                    "use App\\Entity\\Project;\nuse Doctrine\\DBAL\\Connection;\n",
                ),
                (
                    "src/Controller/ProjectController.php",
                    "show(Project $project): JsonResponse\n    {\n",
                    "show(Project $project, Connection $connection): JsonResponse\n    {\n"
                    "        $connection->executeStatement('INSERT INTO audit VALUES (1)');\n\n",
                ),
            ],
            "missing-tenant-scope": [
                (
                    "src/EventListener/TenantFilterListener.php",
                    "#[AsEventListener(event: KernelEvents::REQUEST, priority: 5)]\n",
                    "",
                )
            ],
            "bypass-tenant-scope": [
                (
                    "src/Controller/TaskController.php",
                    "        $task = $entityManager",
                    "        $entityManager->getFilters()->disable('tenant');\n        $task = $entityManager",
                )
            ],
            "missing-authorization": [
                (
                    "src/Controller/TaskController.php",
                    "    #[IsGranted('complete', subject: 'task')]\n",
                    "",
                )
            ],
            # With the entity value resolver, loading without the voter is the same change.
            "load-without-policy": [
                (
                    "src/Controller/TaskController.php",
                    "    #[IsGranted('complete', subject: 'task')]\n",
                    "",
                )
            ],
            "mail-in-transaction": [
                (
                    "src/Controller/TaskController.php",
                    "static function () use ($task, $note): void {\n            $task->reminded = true;\n",
                    "static function () use ($task, $note, $mailer): void {\n            $task->reminded = true;\n"
                    "            $mailer->send(new Email()->from('app@example.com')->to('ada@example.com')->subject('Reminder')->text($task->title));\n",
                ),
                (
                    "src/Controller/TaskController.php",
                    "        $mailer->send(\n            new Email()\n                ->from('app@example.com')\n                ->to('ada@example.com')\n                ->subject('Reminder')\n                ->text($task->title),\n        );\n",
                    "",
                ),
            ],
            "raw-sql-tenant": [
                (
                    "src/Controller/TaskController.php",
                    "        $task = $entityManager->getRepository(Task::class)->findOneBy(['id' => $id]) ?? throw $this->createNotFoundException();\n\n"
                    "        return $this->json(['id' => $task->id, 'title' => $task->title]);\n",
                    "        $row = $entityManager->getConnection()->fetchAssociative('SELECT id, title FROM tasks WHERE id = ?', [$id]);\n"
                    "        if ($row === false) {\n            throw $this->createNotFoundException();\n        }\n\n"
                    "        return $this->json($row);\n",
                )
            ],
        },
        "phpstan": {
            "includes": [
                "phpstan/phpstan-symfony/extension.neon",
                "phpstan/phpstan-symfony/rules.neon",
                "phpstan/phpstan-doctrine/extension.neon",
                "phpstan/phpstan-doctrine/rules.neon",
            ],
            "paths": ["src"],
            "container": "var/cache/dev/App_KernelDevDebugContainer.xml",
        },
        "versions": (
            "symfony/framework-bundle",
            "symfony/security-bundle",
            "doctrine/orm",
            "phpstan/phpstan",
            "phpstan/phpstan-symfony",
            "phpstan/phpstan-doctrine",
        ),
    },
}
AUTOLOAD = """<?php
require {vendor!r};
spl_autoload_register(static function (string $class): void {{
    if (str_starts_with($class, 'App\\\\')) {{
        $file = {directory} . '/' . str_replace('\\\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {{
            require $file;
        }}
    }}
}}, true, true);
"""
# PHPStan adds instructions for coding agents when it detects one; keep runs comparable.
AGENT_VARIABLES = ("AI_AGENT", "CLAUDECODE", "CLAUDE_CODE", "CODEX_SANDBOX")
PHP = subprocess.check_output(["php", "-r", "echo PHP_BINARY;"], cwd=ROOT, text=True)


def vendor(framework):
    return ROOT / "vendor" / f"shirakaba-eval-{framework}"


def command(*args, cwd=ROOT, **kwargs):
    env = {k: v for k, v in os.environ.items() if k not in AGENT_VARIABLES}
    return subprocess.run(
        [str(a) for a in args],
        cwd=cwd,
        text=True,
        capture_output=True,
        env=env,
        **kwargs,
    )


def probe(framework, app):
    if framework == "shirakaba":
        script, target = HERE / "probe.php.dist", app / "routes.php"
    else:
        script, target = HERE / framework / "probe.php", app
    process = command(
        PHP,
        "-d",
        "display_errors=stderr",
        script,
        target,
        input=json.dumps([case[:3] for case in CASES.values()]),
    )
    lines = process.stdout.splitlines()
    if not lines or lines[0] != "built":
        if not process.returncode:
            raise RuntimeError(process.stdout)
        message = process.stderr.strip()
        if "Shirakaba\\Core\\InvalidApplication" in message:
            message = message.split("InvalidApplication: ")[-1].split(" in /")[0]
        return {"stage": "build", "error": message[:400]}
    if process.returncode:
        raise RuntimeError(process.stderr)
    failures = {}
    for (name, (_, _, _, status, body)), line in zip(
        CASES.items(), lines[1:], strict=True
    ):
        actual = json.loads(line)
        if actual != [status, body, 0, MAILS.get(name, 0)]:
            failures[name] = actual
    return {"stage": "tests" if failures else None, "failures": failures}


def analyse(framework, app):
    settings = FRAMEWORKS[framework].get("phpstan")
    if settings is None:
        includes = [ROOT / "packages/phpstan/extension.neon"]
        paths = [app / "routes.php", HERE / "shirakaba"]
        container = None
        autoload = ["--autoload-file=" + str(app / "autoload.php")]
        binary = ROOT / "vendor/bin/phpstan"
    else:
        includes = [vendor(framework) / name for name in settings["includes"]]
        paths = [app / path for path in settings["paths"]]
        container = settings.get("container")
        autoload = ["--autoload-file=" + str(app / "autoload.php")]
        binary = vendor(framework) / "bin/phpstan"
    config = "includes:\n" + "".join(f"    - {path}\n" for path in includes)
    config += "parameters:\n    level: max\n    paths:\n"
    config += "".join(f"        - {path}\n" for path in paths)
    if settings is None:
        # The tables with tenant_id come from shirakaba/CreateTables.php.
        config += "    shirakaba:\n        tenantColumns: [tenant_id]\n"
    if container and (app / container).is_file():
        config += f"    symfony:\n        containerXmlPath: {app / container}\n"
    (app / "phpstan.neon").write_text(config)
    analysis = command(
        PHP,
        binary,
        "analyse",
        "--no-progress",
        "--error-format=json",
        "--memory-limit=1G",
        "-c",
        app / "phpstan.neon",
        *autoload,
        cwd=app,
    )
    if analysis.returncode not in (0, 1) or not analysis.stdout:
        raise RuntimeError(analysis.stderr)
    report = json.loads(analysis.stdout)
    if report["errors"]:
        raise RuntimeError(report["errors"])
    return [
        message["message"]
        for file in report["files"].values()
        for message in file["messages"]
    ]


def prepare(framework, app):
    if framework == "shirakaba":
        app.mkdir()
        shutil.copy(HERE / "routes.php.dist", app / "routes.php")
        # As Composer would in an application: rules such as RequiredScopeRule load the
        # entity classes they check.
        (app / "autoload.php").write_text(
            AUTOLOAD.format(
                vendor=str(ROOT / "vendor/autoload.php"),
                directory=repr(str(HERE / "shirakaba")),
            )
        )
        return
    shutil.copytree(
        HERE / framework,
        app,
        ignore=shutil.ignore_patterns("probe.php", "composer.lock"),
    )
    (app / "autoload.php").write_text(
        AUTOLOAD.format(
            vendor=str(vendor(framework) / "autoload.php"),
            directory="__DIR__ . '/" + FRAMEWORKS[framework]["source"] + "'",
        )
    )


def experiment(framework, tmp):
    results = {}
    variants = {"correct": []} | FRAMEWORKS[framework]["mutations"]
    for name, changes in variants.items():
        app = tmp / framework / name
        app.parent.mkdir(exist_ok=True)
        prepare(framework, app)
        for file, old, new in changes:
            code = (app / file).read_text()
            if code.count(old) != 1:
                raise ValueError(f"{framework} {name}: {old}")
            (app / file).write_text(code.replace(old, new))
        # The probe builds first: the Symfony analysis reads the container it compiles.
        outcome = probe(framework, app)
        errors = analyse(framework, app)
        results[name] = {
            "first": "analysis" if errors else outcome["stage"],
            "analysis": errors,
            "probe": outcome,
        }
    return results


def sources_hash():
    digest = hashlib.sha256()
    for path in sorted(ROOT.glob("packages/*/src/**/*.php")):
        digest.update(str(path.relative_to(ROOT)).encode() + b"\0")
        digest.update(hashlib.sha256(path.read_bytes()).digest())
    return digest.hexdigest()


def fixtures():
    files = [HERE / "run.py", HERE / "routes.php.dist", HERE / "probe.php.dist"]
    files += [ROOT / "composer.lock"]
    for framework in ("shirakaba", "laravel", "symfony"):
        files += [
            path for path in sorted((HERE / framework).rglob("*")) if path.is_file()
        ]
    return {
        str(path.relative_to(ROOT)): hashlib.sha256(path.read_bytes()).hexdigest()
        for path in files
    }


def versions():
    found = {}
    for framework in ("laravel", "symfony"):
        lock = json.loads((HERE / framework / "composer.lock").read_text())
        installed = {
            p["name"]: p["version"] for p in lock["packages"] + lock["packages-dev"]
        }
        found[framework] = {
            name: installed[name] for name in FRAMEWORKS[framework]["versions"]
        }
    return found


def differences(defects, record):
    """Earliest stages that differ from a recorded run, as readable lines."""
    recorded = {
        (framework, name): outcome["first"]
        for framework, results in record["defects"].items()
        for name, outcome in results.items()
    }
    current = {
        (framework, name): outcome["first"]
        for framework, results in defects.items()
        for name, outcome in results.items()
    }
    return [
        f"{framework} {name}: recorded {recorded.get((framework, name))}, now {current.get((framework, name))}"
        for framework, name in sorted(recorded.keys() | current.keys())
        if recorded.get((framework, name)) != current.get((framework, name))
    ]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--compare",
        type=Path,
        help="fail when an earliest stage differs from this recorded run",
    )
    args = parser.parse_args()
    for framework in ("laravel", "symfony"):
        if not (vendor(framework) / "autoload.php").is_file():
            raise SystemExit(
                f"Run composer install -d tools/evals/comparison/{framework} first"
            )
    with tempfile.TemporaryDirectory() as directory:
        defects = {
            framework: experiment(framework, Path(directory))
            for framework in FRAMEWORKS
        }
    result = {
        "packageSourcesSha256": sources_hash(),
        "commit": command("git", "rev-parse", "HEAD", check=True).stdout.strip(),
        "dirty": bool(command("git", "status", "--porcelain", check=True).stdout),
        "php": command(PHP, "-r", "echo PHP_VERSION;", check=True).stdout,
        "versions": versions(),
        "sha256": fixtures(),
        "cases": CASES,
        "comparison": {f: d["correct"]["probe"] for f, d in defects.items()},
        "defects": defects,
        "modelRuns": None,
    }
    print(json.dumps(result, indent=2))
    for framework, results in defects.items():
        if results["correct"]["first"]:
            raise SystemExit(f"Reference failed: {framework}")
    # Laravel and Symfony may miss a defect; that is a result. Shirakaba must not regress.
    for name, outcome in defects["shirakaba"].items():
        if name != "correct" and not outcome["first"]:
            raise SystemExit(f"Missed defect: shirakaba {name}")
    # A change that moves a detection stage updates the record in the same commit.
    if args.compare:
        changed = differences(defects, json.loads(args.compare.read_text()))
        if changed:
            raise SystemExit(
                f"Detection differs from {args.compare}:\n" + "\n".join(changed)
            )


if __name__ == "__main__":
    main()
