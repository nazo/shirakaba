# shirakaba.permitArgument: A permit of an unknown policy reaches a service

Repair: decision.

**A. Take the permit from #[Authorize(CancelOrder::class)] on a handler written as a method or function, with /** @param Permit<Order, CancelOrder> $permit */.**

**B. Run the policy where the permit is needed: Permit::check(new CancelOrder(), $principal, $order) returns a Permit<Order, CancelOrder>.**
