# Phase 3: a Quint model of the queue

The bounded experiment the [roadmap](../../roadmap.md) starts Phase 3 with
([formal methods](../2026-12-formal-methods.md) §5–6): model the queue contract, replay the same
traces against the in-memory, database and Redis queues, and decide from the findings whether to
invest further.

## What was built

| Part | Where | Size |
| --- | --- | --- |
| The model: push, reserve, acknowledge, release, fail, the clock; two invariants | `packages/queue/specifications/queue.qnt` | 133 lines |
| Pinned Quint 0.35.0 | `tools/quint/package.json`, `package-lock.json` | 42 MB of `node_modules`, not committed |
| Trace generation without timestamps, so regeneration is reproducible | `tools/quint/traces.php`, `composer spec:traces` | 39 lines |
| 50 traces of 20 steps, seed 20261216 | `tests/conformance/traces/queue/` | 924 KB |
| The replay: each step runs on the queue and its result is compared with the model's | `tests/conformance/QueueModelTest.php` | 181 lines |
| Type check and simulation against the invariants | `composer spec:check` | 2 s |

The replay compares only what a queue returns: which job a reservation takes and its attempt, and
whether acknowledge, release and fail succeed. Jobs carry the model's id in their payload, so the
queues' own ids do not matter and no queue exposes its internals for the test. Replaying the 50
traces takes 0.7 s for the in-memory and SQLite queues; Redis runs under `composer test:databases`.
CI runs `spec:check`, regenerates the traces and fails if they differ from the committed ones.

## Findings

The first replay, before any fix, diverged in 13 of 50 traces on the in-memory queue and 28 on
Redis; the database queue followed the model in all of them.

| # | Finding | Queues | Effect | Fixed |
| --- | --- | --- | --- | --- |
| 1 | The next job is the oldest due one, not the earliest due | In-memory | Tests on the test double saw another order than production | Yes |
| 2 | A lease expires at its last millisecond instead of after it | Redis | A second worker could take a job while the first still held it | Yes |
| 3 | Any reservation after a lease expired cancelled the holder's reservation, even when nobody took the job | Redis | A worker that finished late got `false` from acknowledge, against the documented contract, and the job ran again | Yes |
| 4 | An expired job went back at the time of expiry, not its own | Redis | Another order than the database queue | Yes |
| 5 | Jobs due at the same time were taken in the order of their random ids | Redis | No first-in, first-out among jobs pushed together | Yes |
| 6 | A job whose worker dies is taken again whenever its lease expires, whatever its attempts | All three | A job that kills its worker never fails; `maxAttempts` documents "runs before the job is marked failed" | Yes |

Findings 2 to 5 could have been found by reading the code, and 4 and 5 were noticed that way while
the model was written. The traces turned all of them into reproducible failures with the first
step that diverged, and they will catch the same mistakes when a fourth queue is written. Finding
6 came from the model: the invariant `attemptsWithinLimit` failed in simulation within
milliseconds, before any PHP ran.

The fixes:

- The in-memory queue orders by available time, then id.
- The Redis queue treats a lease as live through its last millisecond, puts an expired job back at
  its own time, lets the holder finish until another worker takes the job, and orders jobs due at
  the same time by a push sequence.
- All three queues fail a due job that already ran `maxAttempts` times instead of handing it out
  again; the model has the same rule, and `attemptsWithinLimit` now holds.

After the fixes all 50 regenerated traces conform on all three queues; they include 12
reservations that fail an exhausted job and 20 reservations at a lease's last second.

## Cost

- The model needed two corrections before it type-checked (`has` does not exist on maps; `next`
  is a built-in name). The replay's first version shared an in-memory SQLite database that the
  database queue's own connections could not see; a temporary file fixed it.
- Quint adds a Node toolchain to development and CI; PHPUnit does not need it, since the traces are
  committed.
- A change to the queue contract changes the model, the traces and possibly the replay's mapping.
  A change that keeps the contract needs nothing.
- The replay is evidence for 50 traces of 20 steps with one queue name, three jobs and fixed lease
  and delay values. It is not a proof: concurrency between workers, several queue names, unique
  keys and the database queue's `SKIP LOCKED` path are outside the model.

## Decision

Keep the model and the replay: they found a design defect (finding 6) and four divergences in a
production queue (2 to 5) at a small cost, and they guard every queue against the contract from
now on.

Do not build `shirakaba/quint` yet. The ITF reading and the replay fit in one 181-line test; a
package would be designed from one example. Revisit it when a second model (the outbox, the
scheduler or connection leases) needs the same reader, and extend the queue model first with
unique keys and several queues, which are the next likely sources of divergence.
