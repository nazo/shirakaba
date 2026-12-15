# shirakaba.effectInTransaction: A network call runs inside a database transaction

Repair: decision.

**A. Run it after the commit: $tx->afterCommit(fn () => $mailer->send($email)) runs only if the transaction commits, and never after a rollback.**

**B. Queue it with the transaction's writer (Jobs::push, QueuedMailer, a database outbox), so the work is committed or rolled back with the data and sent by a worker.**
