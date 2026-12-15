# shirakaba.authorizePermit: A Permit parameter names another policy than #[Authorize]

Repair: decision.

**A. Declare the parameter with the policy the attribute runs: /** @param Permit<Order, CancelOrder> $permit */ for #[Authorize(CancelOrder::class)].**

**B. If the handler needs a permit of another operation, change the attribute to that policy, so the check that runs is the one the type claims.**
