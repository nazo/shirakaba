# shirakaba.scopedTable: SQL reaches a table whose entity requires a scope

Repair: decision.

**A. Read or write the rows through the ORM with the scope: Entities::query(Task::class)->scoped(new InTenant(...)), or the scopes argument of Entities::get(), update() and the other calls.**

**B. If this code must reach every tenant's rows, such as administration or a test fixture, add its path to shirakaba.unscopedPaths, and keep that list short.**
