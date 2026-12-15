<?php

declare(strict_types=1);

namespace Shirakaba\Core;

use Psr\Http\Server\MiddlewareInterface;

/**
 * Middleware that enforces access before invoking the next handler.
 * Merely loading credentials does not qualify. Refuse missing credentials with 401
 * and insufficient permissions with 403 (design/04-routing-and-handlers.md).
 */
interface RequiresAccess extends MiddlewareInterface {}
