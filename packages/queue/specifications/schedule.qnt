// Scheduled tasks (design/10-background-work.md): system cron runs schedule:run every minute on
// every server, and each due task is claimed and its job pushed in one transaction, so it runs
// once per minute slot. One step is one run on some server; the database serialises runs on the
// (task, slot) key, so the steps inside a run are not interleaved. Traces of this model are replayed
// against Schedule on SQLite, MySQL and PostgreSQL by ScheduleModelTest;
// docs/research/evals/phase-3-quint.md records the experiment.
module schedule {
  // "minutely" is due every minute, "even" on even minutes. A run takes them in this order.
  pure val TASKS = ["even", "minutely"]
  pure val MAX_MINUTE = 4

  type Outcome = { kind: str, pushed: List[str], failed: List[str] }

  var now: int
  // Claimed (task, slot) pairs, and the jobs pushed, in order.
  var runs: Set[(str, int)]
  var jobs: List[(str, int)]
  // Pairs whose run failed; another run in the same minute may still push them.
  var failures: Set[(str, int)]
  var outcome: Outcome

  def due(task: str, minute: int): bool = task == "minutely" or minute % 2 == 0

  action init = all {
    now' = 0,
    runs' = Set(),
    jobs' = List(),
    failures' = Set(),
    outcome' = { kind: "", pushed: List(), failed: List() },
  }

  // One run of schedule:run at the current minute, in which the tasks in `failing` fail to build
  // or push their job. Each due task not claimed yet is claimed and pushed; a failure rolls back
  // that task's claim and the run goes on with the next task, which the replay checks by comparing
  // what each run pushed and what failed.
  action runOnce(failing: Set[str]): bool = {
    val due_ = TASKS.select(t => due(t, now) and not(runs.contains((t, now))))
    val pushed = due_.select(t => not(failing.contains(t)))
    val failed = due_.select(t => failing.contains(t))
    all {
      runs' = runs.union(pushed.foldl(Set(), (s, t) => s.union(Set((t, now))))),
      jobs' = pushed.foldl(jobs, (l, t) => l.append((t, now))),
      failures' = failures.union(failed.foldl(Set(), (s, t) => s.union(Set((t, now))))),
      now' = now,
      outcome' = { kind: "run", pushed: pushed, failed: failed },
    }
  }

  action tick: bool = all {
    now < MAX_MINUTE,
    now' = now + 1,
    runs' = runs,
    jobs' = jobs,
    failures' = failures,
    outcome' = { kind: "tick", pushed: List(), failed: List() },
  }

  action step = any {
    nondet failing = oneOf(Set(Set(), Set(), Set("even"), Set("minutely")))
    runOnce(failing),
    tick,
  }

  // A task's job is pushed at most once per slot, however many runs there are.
  val oncePerSlot = jobs.indices().forall(i => jobs.indices().forall(j => i == j or jobs[i] != jobs[j]))

  // A slot is claimed exactly when its job was pushed: a failure leaves no claim behind.
  val claimedIffPushed = runs == jobs.indices().map(i => jobs[i])
}
