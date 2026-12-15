# shirakaba.guardedField: a guarded field is changed without its policy

Repair: decision.

**A. If this is the operation the policy guards, get the resource through it: declare the handler parameter as #[Authorize(CancelOrder::class)] Order $order, or #[Authorize(CancelOrder::class)] Permit $permit on a method with @param Permit<Order, CancelOrder> $permit, and change the entity it gives (or $permit->resource) instead of loading it yourself.**

**B. In a service, take a Permit<Order, CancelOrder> parameter and change $permit->resource, so callers must run the policy first.**

**C. If another operation must change the field too, give it its own policy and list the field in that policy's #[Guards] as well.**

**D. If the change must happen without a principal, such as in a job or a command, use a policy there too, or move the change to code outside the analysed paths and keep that short.**
