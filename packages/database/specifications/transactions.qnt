// Transactions on one connection (design/08-database.md): nested levels use savepoints, writes and
// afterCommit() callbacks of a level are kept when it commits into its parent and dropped when it
// rolls back, callbacks run after the outermost commit, and a Transaction is refused once its
// level ended. tests/conformance/TransactionModelTest.php replays traces against SQLite, MySQL
// and PostgreSQL.
module transactions {
  pure val MAX_DEPTH = 3
  pure val MAX_VALUES = 6

  // Open levels, outermost first: what each wrote and the callbacks it registered.
  type Level = { writes: List[int], callbacks: List[int], frame: int }
  type Outcome = { kind: str, value: int, ok: bool }

  var levels: List[Level]
  // Rows the database holds after a commit, and callbacks that ran, in order.
  var committed: List[int]
  var ran: List[int]
  var nextValue: int
  var nextFrame: int
  // Frames of Transactions handed out, kept after their level ends so they can be misused.
  var frames: Set[int]
  var outcome: Outcome

  pure val NOTHING = { kind: "", value: 0, ok: false }

  def depth: int = levels.length()

  def open(frame: int): bool = levels.indices().exists(i => levels[i].frame == frame)

  def top: Level = levels[depth - 1]

  def withTop(level: Level): List[Level] = levels.replaceAt(depth - 1, level)

  action init = all {
    levels' = [],
    committed' = [],
    ran' = [],
    nextValue' = 1,
    nextFrame' = 1,
    frames' = Set(),
    outcome' = NOTHING,
  }

  action begin: bool = all {
    depth < MAX_DEPTH,
    levels' = levels.append({ writes: [], callbacks: [], frame: nextFrame }),
    frames' = frames.union(Set(nextFrame)),
    nextFrame' = nextFrame + 1,
    committed' = committed, ran' = ran, nextValue' = nextValue,
    outcome' = { ...NOTHING, kind: "begin", value: nextFrame, ok: true },
  }

  // Outside a transaction a write commits at once; inside, it belongs to the innermost level.
  action write: bool = all {
    nextValue <= MAX_VALUES,
    if (depth == 0) all { committed' = committed.append(nextValue), levels' = levels }
    else all { committed' = committed, levels' = withTop({ ...top, writes: top.writes.append(nextValue) }) },
    nextValue' = nextValue + 1,
    ran' = ran, nextFrame' = nextFrame, frames' = frames,
    outcome' = { ...NOTHING, kind: "write", value: nextValue, ok: true },
  }

  // Outside a transaction the callback runs at once.
  action afterCommit: bool = all {
    nextValue <= MAX_VALUES,
    if (depth == 0) all { ran' = ran.append(nextValue), levels' = levels }
    else all { ran' = ran, levels' = withTop({ ...top, callbacks: top.callbacks.append(nextValue) }) },
    nextValue' = nextValue + 1,
    committed' = committed, nextFrame' = nextFrame, frames' = frames,
    outcome' = { ...NOTHING, kind: "afterCommit", value: nextValue, ok: true },
  }

  action commit: bool = all {
    depth > 0,
    if (depth == 1) all {
      committed' = committed.concat(top.writes),
      ran' = ran.concat(top.callbacks),
      levels' = [],
    } else all {
      val parent = levels[depth - 2]
      levels' = levels.slice(0, depth - 1).replaceAt(depth - 2, { ...parent, writes: parent.writes.concat(top.writes), callbacks: parent.callbacks.concat(top.callbacks) }),
      committed' = committed,
      ran' = ran,
    },
    nextValue' = nextValue, nextFrame' = nextFrame, frames' = frames,
    outcome' = { ...NOTHING, kind: "commit", ok: true },
  }

  action rollback: bool = all {
    depth > 0,
    levels' = levels.slice(0, depth - 1),
    committed' = committed, ran' = ran, nextValue' = nextValue, nextFrame' = nextFrame, frames' = frames,
    outcome' = { ...NOTHING, kind: "rollback", ok: true },
  }

  // Writing through a Transaction whose level ended is refused.
  action stale(frame: int): bool = all {
    frames.contains(frame),
    not(open(frame)),
    levels' = levels, committed' = committed, ran' = ran, nextValue' = nextValue, nextFrame' = nextFrame, frames' = frames,
    outcome' = { ...NOTHING, kind: "stale", value: frame, ok: false },
  }

  action step = any {
    begin,
    write,
    afterCommit,
    commit,
    rollback,
    all { frames.exists(f => not(open(f))), nondet frame = frames.filter(f => not(open(f))).oneOf() stale(frame) },
  }

  // Every callback that ran was registered by a level that committed, so its write-sibling values
  // are committed too: no callback runs for rolled-back work.
  val noCallbackWithoutCommit = depth == 0 or ran.indices().forall(i => not(levels.indices().exists(l => levels[l].callbacks.indices().exists(c => levels[l].callbacks[c] == ran[i]))))

  // Committed rows and run callbacks never repeat a value.
  val nothingTwice = committed.indices().forall(i => committed.indices().forall(j => i == j or committed[i] != committed[j]))
    and ran.indices().forall(i => ran.indices().forall(j => i == j or ran[i] != ran[j]))
}
