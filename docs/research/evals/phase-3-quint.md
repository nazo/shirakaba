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

## Bounded verification

Simulation samples behaviours; `quint verify` checks every behaviour up to a number of steps with
Apalache. `composer spec:verify` runs it with all three invariants. Apalache 0.62.4 needs Java 21:
CI uses the runner's Java 21 in a non-blocking job, as Steins does, and a machine without it
points `APALACHE_ENDPOINT` at the same Apalache in an `eclipse-temurin:21-jre` container
(`tools/quint/verify.php` shows the command).

| Model | Steps | Result | Time |
| --- | --- | --- | --- |
| Before the fix for finding 6 | 7 | Violation of `attemptsWithinLimit`: push, reserve, 11 s, reserve, 11 s, reserve | 13 s |
| After the fix | 5 / 6 | No violation | 6 s / 66 s |
| After the fix | 7, 10 | Not finished after 25 minutes | |
| With unique keys and several queues | 5 / 6 | No violation | 15 s / 70 s |

Six steps cover the shortest run that broke the invariant before the fix. Each step more multiplies
the time by about ten, so the bound grows with faster solvers or a smaller model, not by waiting.

## Unique keys and several queues

The model now pushes to queue `a` or `b` with or without a unique key, and reserves from `{a}`,
`{b}` or both. A key is taken while its job waits or runs, and failing or finishing frees it; the
invariant `uniqueKeysAreUnique` says at most one job holds a key. The Redis queue answers `true` to
every push and drops a duplicate when it reaches Redis, as documented, so the replay compares its
push results through the reservations that follow rather than directly.

The 50 regenerated traces include 69 pushes refused for a taken key and 54 reservations from both
queues. All three queues followed the model on the first run: the extension found nothing new,
which is evidence that the fixes above left the queues consistent where the first model did not
look.

## Transactions and afterCommit()

The second model, `packages/database/specifications/transactions.qnt`, describes
`Writer::transaction()` with savepoints and `afterCommit()`. A level holds its writes, its callbacks
and a frame number; `begin` opens a level up to three deep, `write` and `afterCommit` add to the
innermost one, `commit` hands both to the level below (or, at the outermost level, makes the writes
visible and runs the callbacks), `rollback` drops them, and `stale` uses the `Transaction` of a
level that has ended, which must throw. The invariants say that no callback runs before its writes
are committed (`noCallbackWithoutCommit`) and that nothing is written or run twice (`nothingTwice`).

`tests/conformance/TransactionModelTest.php` replays the 50 traces against SQLite, MySQL and
PostgreSQL. Since `transaction()` takes a closure, each level runs in a Fiber that suspends between
steps; after each step a second connection reads the committed rows, which are compared with the
model together with the callbacks that ran. The reading of ITF traces moved to
`tests/conformance/Itf.php`, which both replays use, and `tools/quint/models.php` lists the models
that `spec:check`, `spec:traces` and `spec:verify` go through.

All three databases followed the model on the first run (150 tests). The traces open three levels
44 times, roll back a nested level holding callbacks 4 times, use an ended `Transaction` 206 times,
run callbacks at an outermost commit 11 times and write without a transaction 96 times. As a check
that the replay can fail, removing the line that drops a rolled-back savepoint's callbacks made 8 of
the 50 traces fail on every database.

`quint verify` with both invariants: 5 steps in 3 s, 6 in 7 s and 8 in 370 s, without a violation;
10 steps had not finished after 30 minutes.
The model is smaller than the queue's, so the same time covers two more steps.

## The transactional outbox

The third model, `packages/queue/specifications/outbox.qnt`, follows an order from its transaction
to its charge. One transaction inserts the order and pushes its job, then commits or rolls back; a
worker takes the next due job and succeeds, fails (retried after ten seconds until the third
attempt fails the job), or dies before or after the handler's transaction commits, keeping the
lease; the handler charges the order through `Inbox::once()`. The invariants say that nothing of a
rolled-back order is queued or charged, that no committed order loses its job, that an order is
charged at most once, that an acknowledged job's order was charged, that a job is delivered again
only after a delivery that did not finish, and that attempts stay within the limit.

`tests/conformance/OutboxModelTest.php` replays the 50 traces against `DatabaseQueue`, `JobRunner`
and `Inbox` on SQLite, MySQL and PostgreSQL. A successful or failing worker is `JobRunner::runNext()`
with a fixed retry delay; a crash reserves the job and stops before the handler, or after its
transaction commits, so neither acknowledges nor releases it. After every step the committed
orders, the charges per order and the jobs (pending, failed or gone, with their attempts) must be
the model's, and the job a worker took must be the model's. After the trace, workers run until no
job is due, and every committed order must end charged exactly once or with its job failed, which
is the liveness half of the outbox ("every committed job is eventually delivered or failed") that
the invariants cannot state.

All three databases followed the model on the first run (150 tests). The traces commit 73 orders
and roll back 77, and deliver 44 jobs again; workers succeed 36 times, fail 35 times, die before the
charge 36 times and after it 34 times. Two planted defects were caught: `Inbox::once()` running the
work again for a recorded key failed 18 of the 50 traces, and `DatabaseQueue::push()` writing on its
own connection instead of the caller's transaction failed all 50.

`quint verify` with all six invariants: 5 steps in 12 s and 6 in 75 s, without a violation. Without
the inbox, Apalache finds the shortest double charge in 2 s at 5 steps: commit, a worker dies after
the charge, the lease expires, and the job runs again.

The Redis queue is outside this model: it pushes after the commit, so a job is lost when the process
dies in between, as the design states; a model of it would fail `noJobLost` by design.

## Scheduled tasks

The fourth model, `packages/queue/specifications/schedule.qnt`, describes `Schedule::run()`: one
step is one run on some server at the current minute, in which chosen tasks fail to build their
job, and the clock moves a minute at a time. Two tasks are due every minute and every other
minute. The invariants say that a task's job is pushed at most once per slot and that a slot is
claimed exactly when its job was pushed. Runs on different servers are not interleaved inside a
run: the database serialises them on the `(task, slot)` key, and a process that holds one open
transaction while another waits on it cannot be replayed in one PHP process.

Writing the model found a defect before any trace ran. `run()` let a task's exception escape, so
the tasks after it were not pushed that minute, and a task whose job always fails skipped every
task after it, every minute. The model says a failure rolls back only its own claim. Replayed
against the code as it was, 27 of the 50 traces failed, each where the first task failed on an
even minute and the other was not pushed. `run()` now goes on with the other tasks and throws
`ScheduleFailed` at the end, and `schedule:run` prints what was queued and what failed and exits
with 1. All 50 traces then passed on SQLite, MySQL and PostgreSQL.

`quint verify` with both invariants: 6 steps in 5 s and 10 in 71 s, without a violation. The model
is small, and its invariants hold by construction for a sequential model; its value was the
statement of what a failure may do, which the code did not meet, and the replay that checks it.

## Connection leases

The fifth model, `packages/database/specifications/leases.qnt`, describes a worker process that
leases connections, keeps one idle connection for reuse, and applies each lease's session
setting, the tenant a row-level security policy reads, before its statements. One step leases,
chooses a setting, runs a statement, runs a transaction that sets the value and then commits,
rolls back or fails to commit, releases, or uses a Reader kept after its lease. The invariants say
that no two live leases share a connection, that a statement sees the setting its lease chose,
and that what a lease believes the server has is true unless it knows it does not know.

Writing the model raised the question of a failed commit: the server rolls the transaction
back, undoing a `set_config` made in it, while the connection marked settings unknown only on a
rollback it issued itself. The model was written with the failed commit treated as a rollback,
and simulation of a copy that kept the belief found the shortest counterexample in five steps:
choose a tenant, set it in a transaction whose commit fails, and the next statement runs without
it. Replayed on PostgreSQL, where a duplicate under a deferred unique constraint fails the
commit, 11 of the 50 traces failed for this reason: five where a later statement saw the old
value and six where a later transaction did not set the value again because the connection
believed it was set. The fix marks the settings and the statement time limit unknown after a
failed commit too, and a test with a deferred foreign key on SQLite keeps it. All 50 traces then
passed; the pool, the refusal of stale Readers and the reset before reuse followed the model from
the start.

`quint verify` with the three invariants: 5 steps in 9 s and 6 in 41 s, without a violation.

## Cost

- The model needed two corrections before it type-checked (`has` does not exist on maps; `next`
  is a built-in name). The replay's first version shared an in-memory SQLite database that the
  database queue's own connections could not see; a temporary file fixed it.
- Quint adds a Node toolchain to development and CI; PHPUnit does not need it, since the traces are
  committed. `quint run` fetches a Rust evaluator from the GitHub API without a token, which the
  shared addresses of CI runners exhaust; CI fetches it first with the workflow's token
  (`tools/quint/evaluator.sh`).
- The transactions model needed no correction; its replay needed the `@throws LogicException`
  that `Reader` and `Writer` statement methods now declare for a released lease or an ended
  `Transaction`, and a rollback of the levels a trace leaves open, without which the next test
  found SQLite locked.
- The outbox model and its replay needed no correction beyond reading ITF maps
  (`Itf::entries()`); the replay fixes the retry delay with `RetryPolicy` without jitter.
- A change to the queue contract changes the model, the traces and possibly the replay's mapping.
  A change that keeps the contract needs nothing.
- The replay is evidence for 50 traces of 20 steps with one queue name, three jobs and fixed lease
  and delay values. It is not a proof: concurrency between workers, several queue names, unique
  keys and the database queue's `SKIP LOCKED` path are outside the model.

## Decision

Keep the model and the replay: they found a design defect (finding 6) and four divergences in a
production queue (2 to 5) at a small cost, and they guard every queue against the contract from
now on.

Keep the transactions model and its replay as well: they found nothing, but they now guard
savepoints, `afterCommit()` and ended `Transaction`s on three databases, which `Inbox::once()` and
mail sent after the commit rely on.

Keep the outbox model and its replay: they found nothing either, but they check the composition
that applications rely on, a job committed with its order and an effect that happens once across
crashes, where the other two models check the parts.

Keep the schedule and lease models and their replays: each found a defect in failure handling
(a task that fails, a commit that fails), which the existing tests did not exercise.

Do not build `shirakaba/quint`. The second to fifth models needed the same trace reader, but the reader is
about 80 lines in `tests/conformance/Itf.php`, and what differs between the replays (driving a
closure-based API with Fibers, comparing through a second connection, Redis answering every push,
simulating a crash by bypassing `JobRunner`)
is not something a package would share. Revisit it when something outside this repository replays
a model, which would need the reader and a harness with shrinking as public API.
