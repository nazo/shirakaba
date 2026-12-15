<?php

declare(strict_types=1);

namespace Shirakaba\Auth;

use Attribute;

/**
 * Fields of a policy's resource that only code which went through the policy may change
 * (design/09-security.md):
 *
 *     #[Guards('status')]
 *     final readonly class CancelOrder implements Policy { ... }
 *
 * The resource is the class find() returns. `shirakaba/phpstan` reports `Entities::change()` and
 * `Entities::patch()` that set a guarded field on an entity that did not come from
 * `#[Authorize(CancelOrder::class)]` or from the resource of a `Permit<Order, CancelOrder>`. A
 * field several operations change lists the field on each of their policies. It has no effect at
 * run time.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Guards
{
    /** @var list<string> */
    public array $fields;

    public function __construct(string ...$fields)
    {
        $this->fields = array_values($fields);
    }
}
