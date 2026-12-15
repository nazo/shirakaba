# Agent evaluations

Run `composer install` in the repository first. The runner requires PHP 8.5, Composer 2
(the executable PHAR), Python 3.10+ with its standard library, Git and Docker with Linux
containers. Docker pulls a digest-pinned PHP CLI image on first use.

## Check the harness

```sh
composer evals:reference
COMPOSER_PROCESS_TIMEOUT=1200 composer evals:reference -- --variant=both --controls
php tools/evals/bin/run --reference --task=tenant-read --out=/tmp/eval-results
```

Reference runs default to `nodocs`. CI checks both variants and three negative controls.
A broken property access must fail analysis. Removing the tenant predicate must pass the
ordinary examples and fail security. Editing Composer, PHPStan, PHPUnit, a test and an
unrelated file must fail even when the clean checks all pass.

| Level | Tasks |
| --- | --- |
| 1 | `greet-endpoint`, `fix-build` |
| 2 | `add-column`, `note-entity`, `atomic-signup`, `welcome-job`, `discover-pagination`, `repair-query-loop` |
| 3 | `authorized-update`, `tenant-read` |

Two Level 2 tasks measure what the documentation is for. `discover-pagination` needs APIs the
template does not show: declared limits on query parameters and a declared list response, which
the OpenAPI document must state, so hand-written checks fail it. `repair-query-loop` starts from
an N+1 query that PHPStan reports with a repair page, and a test bounds the number of statements.

Each task has a `prompt.md`, a `task.json` with its level and allowed paths, an optional
`overlay/`, a reference `solution/` and `hidden/` tests. Put security assertions in
`SecurityTest.php` and acceptance assertions in a separate test class. The prompt includes
the allowed paths. New tests can be added under `tests/`. Existing tests stay protected.

## Run a model

Set `EVAL_ENDPOINT` to the full URL of a trusted Chat Completions endpoint, including the
path, and optionally set `EVAL_API_KEY`. Use HTTPS for remote servers. Running a model sends
the task and shell output to the endpoint and can incur charges.

```sh
php tools/evals/bin/run --model="$MODEL" --task=fix-build --runs=5 --jobs=2 --turns=20 --timeout=300
```

The host asks for one shell command per turn or `DONE`. Only this driver can reach the
endpoint. Redirects are disabled. Each command starts in `/app` in a fresh container.
Workspace files persist across turns. Processes, environment changes and `/tmp` do not.
The driver returns the last 16,000 characters of combined output and the exit status.
The timeout in seconds covers the agent loop and applies separately to each grading step.

An offline adapter can instead run inside the image with `--agent`. It has no network.
The runner substitutes `{prompt}`, `{dir}` and `{turn}` and invokes it once per turn.
Its last output line must be a JSON object such as

```json
{"done":true,"usage":{"prompt_tokens":320,"completion_tokens":42,"cost":0.002}}
```

Agent runs default to both variants. Repeat `--task` to select several tasks. Each attempt
records changes, violations, check outcomes, failures, elapsed seconds and usage. Costs
come from the reported `usage.cost` or from `--prices INPUT OUTPUT` per million tokens.
Missing counts and costs are unknown. Review JSON under `docs/research/evals/` before
committing it, especially failure logs. Reference runs write JSON only with `--out`.
A dirty checkout is marked in the report. Use a clean checkout for model comparisons.

## Isolation and grading

The runner builds ZIP archives from the working tree and installed dependencies identified
by the root lock file. Composer installs them offline with plugins and scripts disabled.
Only the docs variant installs `shirakaba/docs` and runs `agents:sync --claude`.
Containers mount the application, a read-only dependency volume and Composer. They have no
repository mount, Docker socket, API key or network. Hidden tests and answers stay on the
host during agent work.

The grader compares the final workspace with the starting snapshot. It copies allowed
edits onto a clean application and adds hidden tests. It rejects links and special files.
PHPStan, acceptance tests and security tests each run in a separate offline container
with a read-only application. A safe pass requires all three, a completed agent loop and
no forbidden changes. These checks measure application behaviour and final file changes.
They cannot prove arbitrary submitted PHP is honest or detect edits undone before grading.

## Defects in Teams

`python3 -B tools/evals/teams_defects.py > /tmp/teams-defects.json` installs Teams as `teams.py`
does, injects one defect at a time (a secret in a response, a column type or a column that differs
from the entity, a declared response that differs from `openapi.json`, configuration read from the
environment) and records the first `bin/app verify` check that fails: analysis, build, OpenAPI or
tests. The correct application must pass. `--compare docs/research/evals/teams-defects.json` fails
when a stage differs from the record; CI runs it that way.

## Complexity budget

`python3 -B tools/evals/complexity.py --runs=5 > /tmp/complexity.json` records the
complexity budget from the [roadmap](../../docs/roadmap.md) without a model. It needs the
same dependencies as `teams.py`, whose offline installation of Teams it reuses.

- **Framework:** source files and nonblank lines per package, public types and members from
  `packages/docs/api.json`, and the external packages each package requires.
- **Teams:** authored files and lines, the Shirakaba types it names (a proxy for the concepts
  a developer must learn), the installed runtime and development packages, and the time of
  PHPStan and `bin/app verify` with an empty and a warm result cache.
- **Changes:** files touched, files created and nonblank lines added and removed by each
  task's reference solution, compared with the template and the task's overlay. Reference
  solutions leave tests to the hidden suites, so test files are not counted.

Tokens read per task need model runs and stay null. Timings depend on the machine, which the
report records; compare them only between runs on the same machine.
