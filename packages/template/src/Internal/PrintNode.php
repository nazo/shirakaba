<?php

declare(strict_types=1);

namespace Shirakaba\Template\Internal;

/**
 * @internal
 */
final readonly class PrintNode implements Node
{
    public function __construct(
        public Path $path,
        /** Decided from the markup around it in HTML templates; Raw in text templates. */
        public Escape $escape = Escape::Raw,
    ) {}
}
