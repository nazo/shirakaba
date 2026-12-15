# shirakaba.tenantTable: a tenant table is reached without its tenant column

Repair: decision.

**A. If the table holds one tenant's rows per row, map it to an entity with #[RequiredScope] and a scope on the tenant column, and read or write it through Entities::query(...)->scoped(...). This is the reliable fix: the ORM then applies the scope, and shirakaba.scopedTable reports SQL that bypasses it.**

**B. To keep SQL text, compare the tenant column with the current tenant: WHERE id = ? AND organisation_id = ?, or ON o.id = p.organisation_id with a condition on o. With the query builder, call where('organisation_id', '=', $tenant) in the same chain as Select::from(), Update::table() or Delete::from().**

**C. For a table that belongs to a tenant through a parent (the message names the foreign key), either join the parent and compare its tenant column in the same statement, or filter on the foreign key (WHERE project = ?) in the same function or closure that reads the parent with a tenant condition, directly or through a method it calls such as self::requireProject($member, $id, $db).**

**D. For an entity that maps the table without #[RequiredScope], add #[RequiredScope(InTenant::class)] with a scope whose apply() filters on the tenant column, then pass the scope to its queries.**

**E. If this code must reach every tenant's rows, such as administration or a test fixture, add its path to shirakaba.unscopedPaths, and keep that list short.**

The check only sees that the column is compared, not with which value; a test that reads as another tenant still belongs next to each lookup.
