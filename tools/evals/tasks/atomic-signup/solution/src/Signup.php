<?php

declare(strict_types=1);

namespace App;

use Shirakaba\Database\Writer;
use Shirakaba\Orm\Entities;

final readonly class Signup
{
    public static function register(Writer $db, string $name, string $email): int
    {
        return $db->transaction(static function (Writer $db) use ($name, $email): int {
            $user = Entities::insert(new User($name, $email), $db);
            $id = $user->id ?? throw new \LogicException();
            $db->execute("INSERT INTO sent_mails (user_id, kind) VALUES (?, 'welcome')", [$id]);

            return $id;
        });
    }
}
