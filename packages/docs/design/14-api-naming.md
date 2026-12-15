# Public API naming

Callers should be able to predict cardinality, absence and write scope from a method name.
Use this checklist when adding or reviewing a public method.

- Use `fetchAll` for rows, `fetchOne` for at most one row and `fetchValue` for a scalar.
  Document empty results and the distinction between SQL NULL and an absent row.
- Return null from a missing `find` lookup. Throw from a missing `get` lookup. Follow
  inherited PSR contracts. HTTP verb registration is separate from lookup.
- Reserve `of` for value construction. Use `from` for extraction and `in` for scoped access.
- Put the subject before its connection, then optional controls. Use `project` for one
  projection, `projectAll` for a query and `into` for an insert target.
- Mark set writes with `All`. Test empty sets, multiple matches and scope restrictions.
- Check PHPStan, regenerate the catalogue and exercise an installed example. The naming
  rule checks declarations. Tests must still establish exception and write behaviour.

## Migrating earlier checkouts

On EntityQuery replace fetch, first and into with fetchAll, fetchOne and projectAll.
Replace update, delete and forceDelete on that query with updateAll, deleteAll and
forceDeleteAll. Use Entities::project for a single entity. Leave Insert::into unchanged.

Replace RequestScope::of and ClientAddress::of with from, Session::of with Session::in,
Session::get with Session::value and RouteDefinition::getName with routeName.
Pass channels and payload before the writer when publishing. Pass tags as an array
before the writer to QueryCache::invalidate. Pass the instant before the writer when
pruning rate limits. SchemaDiff::migration takes entities, class name, connection and
then namespace.
