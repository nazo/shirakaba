# Offline measurements

The [Phase 1 run](../../../docs/research/evals/phase-1-offline.json), recorded from the clean
commit `bf95eb1`, caught the missing viewer requirement during the build. The missing tenant
predicate still required an HTTP test and PHPStan detected the write on GET. The table below
records Phase 0C.


From the repository root, with the root development dependencies installed, PHP 8.5,
PDO SQLite and Python 3.10 or newer, run the following commands.

```sh
composer install -d tools/evals/comparison --no-plugins --no-scripts
python3 tools/evals/comparison/run.py > /tmp/offline.json
```

The [Phase 0C run](../../../docs/research/evals/phase-0c-offline.json) used a modified
checkout, so its commit identifies the base only; the Phase 1 run has `"dirty": false`.
Compare the fixture, lock and package source hashes before comparing results. The Phase 0C
snapshot includes ongoing safety changes and cannot establish their effect against an earlier
revision.

## HTTP contracts

All three implementations passed all ten cases. Each case specifies the GET target,
fixture token, expected status and expected JSON for successful responses. The cases
cover a greeting with a required name, a tenant-scoped project lookup and adding an
opt-in nickname while keeping the original user response unchanged. Each request must
leave the audit table empty. Failures list status, decoded success body and audit row
count. Error bodies are outside the contract.

Each process starts with the same in-memory SQLite data. Shirakaba uses TestClient
and bearer authentication. Laravel's router and Symfony's URL matcher share the same
PHP handlers, fixture identity mapping and HttpFoundation responses. These are routing
component checks, with no full application boot or production authentication in the
two comparison fixtures. They measure contract parity only.

## Defect detection

The driver copies the Shirakaba routes to a temporary directory and applies one
mutation per copy. It runs PHPStan at maximum level with the Shirakaba extension,
then builds and probes each application even after a diagnostic. A null first stage
means no detection. The command fails on a failed reference or a missed mutation.
Unexpected process errors abort the experiment.

| Variant | Earliest detection | Observation |
| --- | --- | --- |
| Correct | None | No false alarm on this control |
| Remove the viewer requirement | Tests | Anonymous user request returned 200 |
| Remove the tenant predicate | Tests | Another tenant's project returned 200 |
| Insert an audit row on GET | Analysis | The handler requested a Writer |

The two access defects reached the tests without a build error. No separate runtime
monitor was exercised. Model trials, costs, spread, interventions and comparisons with
each framework's usual development tools remain unmeasured.
