<?php

declare(strict_types=1);

namespace Shirakaba\Core;

use LogicException;

/**
 * The application definition is invalid: a route, handler or extractor was set up wrongly.
 * Raised while building, never while handling a request.
 */
final class InvalidApplication extends LogicException
{
    public function __construct(string $message, int $code = 0, ?\Throwable $previous = null)
    {
        if (!str_contains($message, Messages::DIRECTORY . '/')) {
            $message .= str_contains($message, '[route.access]') ? Messages::see('route-access') : Messages::see('build');
        }
        parent::__construct($message, $code, $previous);
    }
}
