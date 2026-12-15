// The transactional outbox end to end (design/10-background-work.md): an order and its job are
// written in one transaction, a worker runs the job, and the handler charges the order through
// Inbox::once(), so a job delivered again after a crash does not charge twice. Traces of this
// model are replayed against DatabaseQueue, JobRunner and Inbox on SQLite, MySQL and PostgreSQL
// by OutboxModelTest; docs/research/evals/phase-3-quint.md records the experiment.
module outbox {
  // A job, keyed by its order. state: "waiting" (due at availableAt), "running" (a worker died
  // holding it until the last second of its lease), "done" (acknowledged) or "failed".
  type Job = { availableAt: int, attempts: int, until: int, state: str }

  // What the last action did, for comparison with the implementation.
  type Outcome = { kind: str, order: int, attempt: int }

  pure val LEASE = 10
  pure val RETRY = 10
  pure val MAX_ATTEMPTS = 3
  pure val MAX_ORDERS = 3

  var now: int
  // Committed orders, and the number every order placed so far, committed or not.
  var orders: Set[int]
  var nextOrder: int
  var jobs: int -> Job
  // Inbox keys, and how many times the charge was written, by order.
  var inbox: Set[int]
  var charges: int -> int
  // How many times a worker took the job, and how many of those ended without finishing it.
  var deliveries: int -> int
  var interruptions: int -> int
  var outcome: Outcome

  pure val NOTHING = { kind: "", order: 0, attempt: 0 }

  def takeable(o: int): bool = {
    val j = jobs.get(o)
    j.availableAt <= now and (j.state == "waiting" or (j.state == "running" and j.until < now))
  }

  // A takeable job that already ran MAX_ATTEMPTS times is failed instead of run again.
  def exhausted(o: int): bool = takeable(o) and jobs.get(o).attempts >= MAX_ATTEMPTS

  // The earliest available time first, then the job pushed first, which is the lower order.
  def first(a: int, b: int): bool = {
    val ja = jobs.get(a)
    val jb = jobs.get(b)
    ja.availableAt < jb.availableAt or (ja.availableAt == jb.availableAt and a < b)
  }

  def nextJob: int = jobs.keys().filter(o => takeable(o) and not(exhausted(o))).fold(0, (best, o) => if (best == 0 or first(o, best)) o else best)

  def withoutExhausted: int -> Job = jobs.keys().mapBy(o => if (exhausted(o)) { ...jobs.get(o), state: "failed" } else jobs.get(o))

  // Inbox::once(): the charge is written only the first time the order's key is recorded.
  def charged(o: int): int -> int = if (inbox.contains(o)) charges else charges.setBy(o, n => n + 1)

  action init = all {
    now' = 0,
    orders' = Set(),
    nextOrder' = 1,
    jobs' = Map(),
    inbox' = Set(),
    charges' = Map(),
    deliveries' = Map(),
    interruptions' = Map(),
    outcome' = NOTHING,
  }

  // One transaction inserts the order and pushes its job, then commits or rolls back.
  action place(commit: bool): bool = all {
    nextOrder <= MAX_ORDERS,
    orders' = if (commit) orders.union(Set(nextOrder)) else orders,
    jobs' = if (commit) jobs.put(nextOrder, { availableAt: now, attempts: 0, until: 0, state: "waiting" }) else jobs,
    charges' = charges.put(nextOrder, 0),
    deliveries' = deliveries.put(nextOrder, 0),
    interruptions' = interruptions.put(nextOrder, 0),
    nextOrder' = nextOrder + 1,
    inbox' = inbox,
    now' = now,
    outcome' = { ...NOTHING, kind: if (commit) "commit" else "rollback", order: nextOrder },
  }

  // A worker takes the next job. "succeed" charges and acknowledges; "fail" throws before
  // charging and is retried after RETRY seconds until the last attempt, which fails the job;
  // "crashBefore" dies before the charge commits and "crashAfter" after, both holding the lease.
  action work(result: str): bool = {
    val o = nextJob
    val j = jobs.get(o)
    val attempt = j.attempts + 1
    val jobs1 = withoutExhausted
    if (o == 0) all {
      jobs' = jobs1,
      inbox' = inbox,
      charges' = charges,
      deliveries' = deliveries,
      interruptions' = interruptions,
      orders' = orders,
      nextOrder' = nextOrder,
      now' = now,
      outcome' = { ...NOTHING, kind: "work" },
    } else all {
      jobs' = jobs1.put(o,
        if (result == "succeed") { ...j, attempts: attempt, until: 0, state: "done" }
        else if (result == "fail" and attempt < MAX_ATTEMPTS) { ...j, attempts: attempt, until: 0, availableAt: now + RETRY, state: "waiting" }
        else if (result == "fail") { ...j, attempts: attempt, until: 0, state: "failed" }
        else { ...j, attempts: attempt, until: now + LEASE, state: "running" }),
      inbox' = if (result == "succeed" or result == "crashAfter") inbox.union(Set(o)) else inbox,
      charges' = if (result == "succeed" or result == "crashAfter") charged(o) else charges,
      deliveries' = deliveries.setBy(o, n => n + 1),
      interruptions' = if (result == "succeed") interruptions else interruptions.setBy(o, n => n + 1),
      orders' = orders,
      nextOrder' = nextOrder,
      now' = now,
      outcome' = { kind: "work", order: o, attempt: attempt },
    }
  }

  action tick(seconds: int): bool = all {
    now' = now + seconds,
    orders' = orders,
    nextOrder' = nextOrder,
    jobs' = jobs,
    inbox' = inbox,
    charges' = charges,
    deliveries' = deliveries,
    interruptions' = interruptions,
    outcome' = { ...NOTHING, kind: "tick", order: seconds },
  }

  action step = any {
    nondet commit = oneOf(Set(true, false))
    place(commit),
    nondet result = oneOf(Set("succeed", "fail", "crashBefore", "crashAfter"))
    work(result),
    nondet seconds = oneOf(Set(1, 5, 10, 11))
    tick(seconds),
  }

  // Nothing of a rolled-back order is queued or charged.
  val nothingFromRollback = jobs.keys().subseteq(orders) and inbox.subseteq(orders)
    and charges.keys().forall(o => charges.get(o) == 0 or orders.contains(o))

  // Every committed order has its job: none is lost between the commit and a worker.
  val noJobLost = orders.subseteq(jobs.keys())

  // An order is charged at most once, however often its job is delivered.
  val chargedAtMostOnce = charges.keys().forall(o => charges.get(o) <= 1)

  // An acknowledged job's order was charged.
  val doneWasCharged = jobs.keys().forall(o => jobs.get(o).state != "done" or charges.get(o) == 1)

  // A job is delivered again only after a delivery that did not finish.
  val duplicatesOnlyAfterInterruption = deliveries.keys().forall(o => deliveries.get(o) <= interruptions.get(o) + 1)

  val attemptsWithinLimit = jobs.keys().forall(o => jobs.get(o).attempts <= MAX_ATTEMPTS)
}
