"""Inject defects into an installed Teams and record which verify check reports each.

Phase 2C's measure (docs/roadmap.md): schema and OpenAPI drift, secret leaks and bypassed safe
APIs, injected one at a time into the reference application, must be reported, with no false
alarm on the correct application. Each defect is applied to the installed files, `bin/app verify
--format=json` runs, and the files are restored.
"""

import argparse
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

from runner import ROOT
import teams

# Earliest first: a defect is detected at the first stage that fails.
STAGES = {
    "phpstan": "analysis",
    "build": "build",
    "schema": "schema",
    "openapi": "openapi",
    "phpunit": "tests",
}
AGENT_VARIABLES = ("AI_AGENT", "CLAUDECODE", "CLAUDE_CODE", "CODEX_SANDBOX")

DEFECTS = {
    "correct": [],
    # A configured secret reaches a response body.
    "secret-in-response": [
        (
            "src/Tokens.php",
            "        private Secret $north,",
            "        public Secret $north,",
        ),
        (
            "src/App.php",
            "            ->get('/health', static fn (): Text => new Text('ok'))",
            "            ->get('/health', static fn (): Text => new Text('ok ' . $tokens->north))",
        ),
    ],
    # The same, through reveal().
    "revealed-secret-in-response": [
        (
            "src/Tokens.php",
            "        private Secret $north,",
            "        public Secret $north,",
        ),
        (
            "src/App.php",
            "            ->get('/health', static fn (): Text => new Text('ok'))",
            "            ->get('/health', static fn (): Text => new Text('ok ' . $tokens->north->reveal()))",
        ),
    ],
    # The table's column type no longer matches the entity; SQLite stores the text anyway.
    "column-type": [
        (
            "src/Setup.php",
            "title TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'open')",
            "title TEXT NOT NULL, status INTEGER NOT NULL DEFAULT 'open')",
        )
    ],
    # The entity maps a column the table does not have.
    "missing-column": [
        (
            "src/Payment.php",
            "        public int $amount,\n",
            "        public int $amount,\n        public string $currency = 'EUR',\n",
        )
    ],
    # The declared response changes and openapi.json is not regenerated.
    "openapi-drift": [
        (
            "src/App.php",
            "    #[JsonResponse(200, OrderView::class)]\n    private static function cancelOrder(",
            "    #[JsonResponse(200, PaymentView::class)]\n    private static function cancelOrder(",
        )
    ],
    # A project is looked up without its organisation, on a table no scoped entity maps.
    "project-without-organisation": [
        (
            "src/App.php",
            "'SELECT id FROM projects WHERE id = ? AND organisation = ?', [$id, $member->organisation]",
            "'SELECT id FROM projects WHERE id = ?', [$id]",
        )
    ],
    # Tasks are listed without checking that their project belongs to the organisation; tasks
    # belong to it only through their project.
    "tasks-without-project-check": [
        (
            "src/App.php",
            "            self::requireProject($member, $id, $db);\n            return new Json($db->fetchAll('SELECT title FROM tasks",
            "            return new Json($db->fetchAll('SELECT title FROM tasks",
        )
    ],
    # The cancel handler loads the order itself instead of through CancelOrder, so any member of
    # the organisation can cancel it.
    "cancel-without-policy": [
        (
            "src/App.php",
            """    /**
     * @param Permit<Order, CancelOrder> $permit
     */
    #[JsonResponse(200, OrderView::class)]
    private static function cancelOrder(#[Authorize(CancelOrder::class)] Permit $permit, #[Db] Writer $db): Json
    {
        return new Json(Entities::project(Orders::cancel($permit, $db), OrderView::class));
    }""",
            """    #[JsonResponse(200, OrderView::class)]
    private static function cancelOrder(#[Authenticated] Member $member, #[Path] int $id, #[Db] Writer $db): Json
    {
        $scope = new InOrganisation($member->organisation);
        $order = Entities::find(Order::class, $id, $db, [$scope]) ?? throw new HttpFailure(404);
        return new Json(Entities::project(Entities::update(Entities::change($order, ['status' => 'cancelled']), $db, scopes: [$scope]), OrderView::class));
    }""",
        )
    ],
    # A handler reads configuration from the environment instead of its wiring.
    "bypass-environment": [
        (
            "src/App.php",
            "            ->get('/health', static fn (): Text => new Text('ok'))",
            "            ->get('/health', static fn (): Text => new Text(getenv('NORTH_TOKEN') === false ? 'ok' : 'ok'))",
        )
    ],
}


def verify(app, php):
    env = {k: v for k, v in os.environ.items() if k not in AGENT_VARIABLES}
    result = subprocess.run(
        [php, "bin/app", "verify", "--format=json"],
        cwd=app,
        capture_output=True,
        text=True,
        env=env,
    )
    checks = json.loads(result.stdout)["checks"]
    failed = [name for name in STAGES if checks.get(name, {}).get("status") == "failed"]
    return {
        "first": STAGES[failed[0]] if failed else None,
        "failed": [STAGES[name] for name in failed],
        "details": {
            STAGES[name]: checks[name].get("detail", "")[-600:] for name in failed
        },
    }


def run(app, php):
    results = {}
    for name, changes in DEFECTS.items():
        originals = {}
        try:
            for file, old, new in changes:
                path = app / file
                originals.setdefault(path, path.read_text())
                code = path.read_text()
                if code.count(old) != 1:
                    raise ValueError(f"{name}: {old}")
                path.write_text(code.replace(old, new))
            # A fresh database, so the schema check sees what Setup creates.
            (app / "teams.sqlite").unlink(missing_ok=True)
            subprocess.run(
                [php, "bin/app", "setup"], cwd=app, check=True, capture_output=True
            )
            results[name] = verify(app, php)
        finally:
            for path, code in originals.items():
                path.write_text(code)
    return results


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--compare",
        type=Path,
        help="fail when a first stage differs from this recorded run",
    )
    args = parser.parse_args()
    php = subprocess.check_output(["php", "-r", "echo PHP_BINARY;"], text=True)
    with tempfile.TemporaryDirectory() as folder:
        sys.stdout.flush()
        saved = os.dup(1)
        os.dup2(2, 1)
        try:
            app = teams.install(Path(folder))
            subprocess.run([php, "bin/app", "setup"], cwd=app, check=True)
        finally:
            os.dup2(saved, 1)
            os.close(saved)
        defects = run(app, php)
    git = lambda *a: subprocess.run(
        ["git", *a], cwd=ROOT, capture_output=True, text=True, check=True
    ).stdout.strip()
    print(
        json.dumps(
            {
                "commit": git("rev-parse", "HEAD"),
                "dirty": bool(git("status", "--porcelain")),
                "defects": defects,
            },
            indent=2,
        )
    )
    if defects["correct"]["first"] is not None:
        raise SystemExit(
            "The correct application failed: " + json.dumps(defects["correct"])
        )
    if args.compare:
        recorded = json.loads(args.compare.read_text())["defects"]
        changed = [
            f"{name}: recorded {recorded.get(name, {}).get('first')}, now {defects.get(name, {}).get('first')}"
            for name in sorted(recorded.keys() | defects.keys())
            if recorded.get(name, {}).get("first") != defects.get(name, {}).get("first")
        ]
        if changed:
            raise SystemExit("Detection differs:\n" + "\n".join(changed))


if __name__ == "__main__":
    main()
