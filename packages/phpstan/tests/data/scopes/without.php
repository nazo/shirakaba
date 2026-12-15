<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Scopes;

use Shirakaba\Database\Reader;
use Shirakaba\Orm\Entities;
use Shirakaba\Orm\NotDeleted;

function without(Reader $db): void
{
    Entities::query(Board::class)->withoutScope(InOrganization::class)->count($db);
    Entities::query(Board::class)->where('title', '=', 'x')->withoutScope(NotDeleted::class)->scoped(new InOrganization(1))->count($db);
    Entities::query(Card::class)->withoutScope(NotDeleted::class, InOrganization::class)->count($db);
}
