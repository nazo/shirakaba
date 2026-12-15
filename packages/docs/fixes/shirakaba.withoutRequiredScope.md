# shirakaba.withoutRequiredScope: A required scope is switched off

Repair: decision.

**A. Pass the tenant scope with scoped() instead of switching it off, taking the tenant from the authenticated principal.**

**B. If this code must reach every tenant's rows, such as administration or a data migration, move it to a path listed in shirakaba.unscopedPaths, and keep that list short.**
