# shirakaba.requiredScope: A required scope is missing

Repair: decision.

**A. Pass the tenant scope to scoped() before executing the query.**

**B. Supply the scopes argument on the corresponding Entities call. Never derive tenant identity from an untrusted request field.**
