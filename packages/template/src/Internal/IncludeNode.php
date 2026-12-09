<?php

declare(strict_types=1);

namespace Shirakaba\Template\Internal;

/**
 * {% include "name" %} or {% include "name" with path %}: another template of the same file type,
 * rendered with the current data object or with the object at the path.
 *
 * @internal
 */
final readonly class IncludeNode implements Node
{
    public function __construct(
        /** The template's name without extension. */
        public string $name,
        public ?Path $with,
        public Position $at,
    ) {}
}
