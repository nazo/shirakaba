// Connection leases with reuse (design/08-database.md): a worker process leases connections for
// requests, gives each back to a one-connection pool when the request ends, and applies the
// request's session settings, such as the tenant a row-level security policy reads, before its
// statements. Traces of this model are replayed against Database on PostgreSQL by
// LeaseModelTest; docs/research/evals/phase-3-quint.md records the experiment.
module leases {
  // A lease: the physical connection it holds, whether it was released, the setting it asked
  // for ("" for none) and what it believes the server has ("?" when unknown).
  type Lease = { pdo: int, released: bool, wanted: str, believed: str }

  // What the last action did: the setting a statement saw, or whether a stale one was refused.
  type Outcome = { kind: str, lease: int, saw: str, refused: bool }

  pure val MAX_LEASES = 4
  pure val VALUES = Set("a", "b")

  var leases: int -> Lease
  var nextLease: int
  var nextPdo: int
  // The setting each physical connection has on the server, and the idle one in the pool (0 for none).
  var server: int -> str
  var idle: int
  var outcome: Outcome

  pure val NOTHING = { kind: "", lease: 0, saw: "", refused: false }

  def live(l: int): bool = leases.keys().contains(l) and not(leases.get(l).released)

  // Before a statement the lease applies its setting unless it believes the server has it.
  def applied(l: int): int -> str = {
    val lease = leases.get(l)
    if (lease.wanted == "" or lease.believed == lease.wanted) server else server.put(lease.pdo, lease.wanted)
  }

  def believing(l: int): int -> Lease = {
    val lease = leases.get(l)
    if (lease.wanted == "") leases else leases.setBy(l, x => { ...x, believed: x.wanted })
  }

  action init = all {
    leases' = Map(),
    nextLease' = 1,
    nextPdo' = 1,
    server' = Map(),
    idle' = 0,
    outcome' = NOTHING,
  }

  // A request leases the idle connection, or a new one, which has no setting.
  action lease: bool = all {
    nextLease <= MAX_LEASES,
    val pdo = if (idle != 0) idle else nextPdo
    all {
      leases' = leases.put(nextLease, { pdo: pdo, released: false, wanted: "", believed: "" }),
      server' = if (idle != 0) server else server.put(pdo, ""),
      nextPdo' = if (idle != 0) nextPdo else nextPdo + 1,
      idle' = 0,
    },
    nextLease' = nextLease + 1,
    outcome' = { ...NOTHING, kind: "lease", lease: nextLease },
  }

  action choose(l: int, value: str): bool = all {
    live(l),
    leases' = leases.setBy(l, x => { ...x, wanted: value }),
    server' = server,
    nextLease' = nextLease,
    nextPdo' = nextPdo,
    idle' = idle,
    outcome' = { ...NOTHING, kind: "choose", lease: l, saw: value },
  }

  // A statement outside a transaction: it sees what the server has after the setting is applied.
  action query(l: int): bool = all {
    live(l),
    val after = applied(l)
    all {
      server' = after,
      leases' = believing(l),
      outcome' = { ...NOTHING, kind: "query", lease: l, saw: after.get(leases.get(l).pdo) },
    },
    nextLease' = nextLease,
    nextPdo' = nextPdo,
    idle' = idle,
  }

  // A transaction that sets `value` and runs a statement, then commits, rolls back, or fails to
  // commit, which the server treats as a rollback. A rollback undoes the SET, so afterwards the
  // lease no longer knows what the server has.
  action transaction(l: int, value: str, end: str): bool = all {
    live(l),
    val lease = leases.get(l)
    val before = server.get(lease.pdo)
    val inside = { ...lease, wanted: value }
    val after = if (inside.believed == value) server else server.put(lease.pdo, value)
    all {
      server' = if (end == "commit") after else server.put(lease.pdo, before),
      leases' = leases.put(l, { ...inside, believed: if (end == "commit") value else "?" }),
      outcome' = { ...NOTHING, kind: end, lease: l, saw: after.get(lease.pdo) },
    },
    nextLease' = nextLease,
    nextPdo' = nextPdo,
    idle' = idle,
  }

  // The request ends: the connection is reset, which clears the setting, and kept in the pool in
  // place of any connection the pool held, which is closed.
  action release(l: int): bool = all {
    live(l),
    val pdo = leases.get(l).pdo
    all {
      leases' = leases.setBy(l, x => { ...x, released: true }),
      server' = server.put(pdo, ""),
      idle' = pdo,
    },
    nextLease' = nextLease,
    nextPdo' = nextPdo,
    outcome' = { ...NOTHING, kind: "release", lease: l },
  }

  // A Reader kept after its lease was released must refuse to run.
  action stale(l: int): bool = all {
    leases.keys().contains(l),
    leases.get(l).released,
    leases' = leases,
    server' = server,
    nextLease' = nextLease,
    nextPdo' = nextPdo,
    idle' = idle,
    outcome' = { ...NOTHING, kind: "stale", lease: l, refused: true },
  }

  action step = any {
    lease,
    nondet l = oneOf(1.to(MAX_LEASES))
    nondet value = oneOf(VALUES)
    nondet end = oneOf(Set("commit", "rollback", "fail"))
    any { choose(l, value), query(l), transaction(l, value, end), release(l), stale(l) },
  }

  // No two live leases share a physical connection.
  val noSharedConnection = leases.keys().forall(a => leases.keys().forall(b =>
    a == b or not(live(a)) or not(live(b)) or leases.get(a).pdo != leases.get(b).pdo
  ))

  // A statement sees the setting its lease asked for.
  val statementsSeeTheirSetting = outcome.kind != "query" or leases.get(outcome.lease).wanted == "" or outcome.saw == leases.get(outcome.lease).wanted

  // A lease that believes a value is right about the server.
  val beliefIsTrue = leases.keys().forall(l => not(live(l)) or leases.get(l).believed == "?" or leases.get(l).believed == server.get(leases.get(l).pdo))
}
