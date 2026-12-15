<?php

declare(strict_types=1);

namespace Shirakaba\OrmBridge;

use Shirakaba\Core\Http\HttpFailure;
use Shirakaba\Core\Http\TranslatesFailures;
use Shirakaba\Orm\EntityNotFound;
use Shirakaba\Orm\StaleEntity;
use Throwable;

/**
 * Answers the ORM's errors for HTTP clients (design/08-database.md): EntityNotFound becomes a 404
 * and StaleEntity a 409, with the ORM's message as the detail. Applications that use the ORM in
 * handlers register it once:
 *
 *     $app->translateFailures(new EntityFailures());
 *
 * Without it, both errors are unexpected failures and answer 500.
 */
final readonly class EntityFailures implements TranslatesFailures
{
    /**
     * The messages name entities only by their #[Table] label, so they are safe to show.
     */
    public function translate(Throwable $error): ?HttpFailure
    {
        return match (true) {
            $error instanceof EntityNotFound => new HttpFailure(404, $error->getMessage(), previous: $error),
            $error instanceof StaleEntity => new HttpFailure(409, $error->getMessage(), previous: $error),
            default => null,
        };
    }
}
