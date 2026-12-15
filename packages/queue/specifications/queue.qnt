// The queue contract (design/10-background-work.md), as one queue's jobs, a clock and the
// reservations workers hold. Traces of this model are replayed against InMemoryQueue,
// DatabaseQueue and RedisQueue by QueueModelTest; docs/research/evals/phase-3-quint.md records
// the experiment.
module queue {
  // token 0: not reserved. until: the last second of the lease. key "": no unique key.
  type Job = { queue: str, key: str, availableAt: int, attempts: int, token: int, until: int, failed: bool }

  // What the last action returned, for comparison with the implementation.
  type Outcome = { kind: str, job: int, attempt: int, ok: bool }

  pure val LEASE = 10
  pure val MAX_ATTEMPTS = 2
  pure val MAX_JOBS = 3

  var now: int
  var jobs: int -> Job
  var nextId: int
  var nextToken: int
  // Reservations handed to workers, kept after they end so stale ones can be tried.
  var issued: Set[(int, int)]
  var outcome: Outcome

  pure val NOTHING = { kind: "", job: 0, attempt: 0, ok: false }

  // A job can be taken when it is due, not failed, and not held by a live lease.
  def takeable(id: int, queues: Set[str]): bool = {
    val j = jobs.get(id)
    and { queues.contains(j.queue), not(j.failed), j.availableAt <= now, j.token == 0 or j.until < now }
  }

  // The next job: the earliest available time first, then the oldest.
  def first(a: int, b: int): bool = {
    val ja = jobs.get(a)
    val jb = jobs.get(b)
    ja.availableAt < jb.availableAt or (ja.availableAt == jb.availableAt and a < b)
  }

  // A takeable job that already ran MAX_ATTEMPTS times, its last worker gone with its lease, is
  // failed instead of run again.
  def exhausted(id: int, queues: Set[str]): bool = takeable(id, queues) and jobs.get(id).attempts >= MAX_ATTEMPTS

  // Across all the given queues: the earliest available time, then the oldest job.
  def nextJob(queues: Set[str]): int = jobs.keys().filter(id => takeable(id, queues) and not(exhausted(id, queues))).fold(0, (best, id) => if (best == 0 or first(id, best)) id else best)

  def withoutExhausted(queues: Set[str]): int -> Job = jobs.keys().mapBy(id => if (exhausted(id, queues)) { ...jobs.get(id), token: 0, until: 0, failed: true, key: "" } else jobs.get(id))

  // A unique key is taken while a job with it waits or runs; failing or finishing frees it.
  def keyTaken(key: str): bool = key != "" and jobs.keys().exists(id => jobs.get(id).key == key and not(jobs.get(id).failed))

  def holds(id: int, token: int): bool = jobs.keys().contains(id) and jobs.get(id).token == token

  action init = all {
    now' = 0,
    jobs' = Map(),
    nextId' = 1,
    nextToken' = 1,
    issued' = Set(),
    outcome' = NOTHING,
  }

  action push(delay: int, queue: str, key: str): bool = all {
    nextId <= MAX_JOBS,
    if (keyTaken(key)) all {
      jobs' = jobs,
      nextId' = nextId,
      outcome' = { ...NOTHING, kind: "push", job: nextId, ok: false },
    } else all {
      jobs' = jobs.put(nextId, { queue: queue, key: key, availableAt: now + delay, attempts: 0, token: 0, until: 0, failed: false }),
      nextId' = nextId + 1,
      outcome' = { ...NOTHING, kind: "push", job: nextId, ok: true },
    },
    nextToken' = nextToken,
    issued' = issued,
    now' = now,
  }

  action reserve(queues: Set[str]): bool = {
    val id = nextJob(queues)
    if (id == 0) all {
      jobs' = withoutExhausted(queues),
      nextId' = nextId,
      nextToken' = nextToken,
      issued' = issued,
      now' = now,
      outcome' = { ...NOTHING, kind: "reserve" },
    } else all {
      jobs' = withoutExhausted(queues).setBy(id, j => { ...j, attempts: j.attempts + 1, token: nextToken, until: now + LEASE }),
      nextId' = nextId,
      nextToken' = nextToken + 1,
      issued' = issued.union(Set((id, nextToken))),
      now' = now,
      outcome' = { kind: "reserve", job: id, attempt: jobs.get(id).attempts + 1, ok: true },
    }
  }

  // acknowledge, release and fail succeed only for the current holder.
  action finish(kind: str, id: int, token: int, delay: int): bool = {
    val ok = holds(id, token)
    all {
      jobs' = if (not(ok)) jobs
        else if (kind == "acknowledge") jobs.keys().exclude(Set(id)).mapBy(k => jobs.get(k))
        else if (kind == "release") jobs.setBy(id, j => { ...j, token: 0, until: 0, availableAt: now + delay })
        else jobs.setBy(id, j => { ...j, token: 0, until: 0, failed: true, key: "" }),
      nextId' = nextId,
      nextToken' = nextToken,
      issued' = issued,
      now' = now,
      outcome' = { ...NOTHING, kind: kind, job: id, ok: ok },
    }
  }

  action tick(seconds: int): bool = all {
    now' = now + seconds,
    jobs' = jobs,
    nextId' = nextId,
    nextToken' = nextToken,
    issued' = issued,
    outcome' = { ...NOTHING, kind: "tick", job: seconds },
  }

  action step = any {
    nondet delay = oneOf(Set(0, 5))
    nondet queue = oneOf(Set("a", "b"))
    nondet key = oneOf(Set("", "k"))
    push(delay, queue, key),
    nondet queues = oneOf(Set(Set("a"), Set("b"), Set("a", "b")))
    reserve(queues),
    all {
      issued.size() > 0,
      nondet held = oneOf(issued)
      nondet kind = oneOf(Set("acknowledge", "release", "fail"))
      nondet delay = oneOf(Set(0, 5))
      finish(kind, held._1, held._2, delay),
    },
    nondet seconds = oneOf(Set(1, 5, 10, 11))
    tick(seconds),
  }

  // At most one live reservation per job: tokens are unique, so this checks that every held
  // job's token was issued for it.
  val liveTokensWereIssued = jobs.keys().forall(id => jobs.get(id).token == 0 or issued.contains((id, jobs.get(id).token)))

  // A job runs at most MAX_ATTEMPTS times, also when its workers die and leases expire.
  val attemptsWithinLimit = jobs.keys().forall(id => jobs.get(id).attempts <= MAX_ATTEMPTS)

  // At most one job holds a unique key while it waits or runs.
  val uniqueKeysAreUnique = jobs.keys().forall(a => jobs.keys().forall(b =>
    a == b or jobs.get(a).key == "" or jobs.get(a).failed or jobs.get(b).failed or jobs.get(a).key != jobs.get(b).key
  ))
}
