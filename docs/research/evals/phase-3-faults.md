# Phase 3: fault injection

The Quint models found their last two defects in failure handling: a scheduled task whose
failure stopped the tasks after it, and a commit whose failure left a session setting believed
applied ([phase-3-quint.md](phase-3-quint.md)). Fault injection looks for the same kind of defect
without writing a model: it fails each operation a scenario sends to the database in turn and
checks what must hold whatever failed.

## Method

`tests/conformance/Faults/` wraps PDO. `FaultyPdo` and the statement class it installs with
`PDO::ATTR_STATEMENT_CLASS` count every operation (a statement run, `exec`, `query`, BEGIN, COMMIT,
ROLLBACK) and make the chosen one throw. "once" fails that operation only, as a deadlock or a
refused statement would; "gone" fails it and every later one, as a lost database would, until the
scenario checks the result. A failed COMMIT rolls back before it throws, as the server does.

`tests/conformance/FaultInjectionTest.php` runs each scenario once without faults to count its
operations, then once per operation with that operation failing, in both modes, with and without
connection reuse, on SQLite. Each scenario checks its invariants after every run and collects
every violation.

| Scenario | Operations | What must hold |
| --- | --- | --- |
| A request inserts an order and pushes its job in a transaction, and sends a mail after the commit | 7, or 9 with reuse | The order, the job and the mail happen together or not at all; the answer is 201 exactly when they did; the next request succeeds |
| A worker runs a job whose handler charges the order through `Inbox::once()`; a dying worker is replaced | 18 to 20 | After the database works again the order is charged exactly once and the job is gone |
| Two tasks are due every minute; a second run in the same minute follows a failed one | 10, or 12 with reuse | Each task's job is pushed once for the minute and its slot claimed once |

## Results

The three scenarios held at every operation in every mode: 12 tests and 152 runs with a fault.
As a check that the scenarios can fail, two planted defects were caught:
`Inbox::once()` running the work again for a recorded key charged an order twice when the
acknowledgement failed after the handler committed, and `DatabaseQueue::push()` writing on its
own connection instead of the caller's transaction left the next request failing.

Extending the boundary beyond the database found one defect. After a commit, `afterCommit()`
callbacks ran in order and the first one that threw stopped the rest, so a queue that was down
cancelled a mail registered after it although the data had committed. Every callback now runs and
`transaction()` throws the first failure afterwards; `DialectConformanceTest` checks it on SQLite,
MySQL and PostgreSQL. It was found by a targeted test of what a failing effect does to the
others, the question fault injection asks, rather than by the database scenarios, whose single
after-commit effect cannot show it.

## Cost and limits

- About 470 lines of tests, no change to the packages for the harness, and under a second on
  SQLite. A planted defect that makes connections wait on SQLite's lock takes minutes, which is
  why the scenarios use one database file and short transactions.
- Only database operations fail. Redis, the mailer's transport and the HTTP client are not
  wrapped; their failures reach code through exceptions, which the after-commit test covers for
  the effects that follow a commit.
- SQLite only: MySQL and PostgreSQL fail in more ways (serialisation failures that are retried,
  connections that die mid-statement), which "once" and "gone" approximate.

## Decision

Keep the harness and the three scenarios in the conformance tests. Add a scenario when a new
component writes to the database in more than one step, and wrap Redis the same way when a
component depends on it for correctness rather than speed.
