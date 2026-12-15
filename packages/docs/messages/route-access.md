# route-access: Route access is ambiguous

Repair: decision.

**A. Use ->public() only for an endpoint intended for anonymous clients.**

**B. Require a non-nullable #[Authenticated] principal or attach middleware implementing RequiresAccess.**
