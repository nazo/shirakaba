<?php

declare(strict_types=1);

namespace Shirakaba\Template\Tests\Fixtures;

use Shirakaba\Template\Html;

final readonly class Profile
{
    /**
     * @param list<Profile> $friends
     */
    public function __construct(
        public string $name,
        public string $url = '/',
        public ?Html $bio = null,
        public array $friends = [],
        public bool $admin = false,
    ) {}
}
