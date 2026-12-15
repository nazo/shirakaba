<?php

declare(strict_types=1);

use Shirakaba\Runtime\Fpm\FpmRuntime;
use Teams\App;
use Teams\Tokens;

require dirname(__DIR__) . '/vendor/autoload.php';

$tokens = new Tokens((string) getenv('NORTH_TOKEN'), (string) getenv('SOUTH_TOKEN'), (string) getenv('NORTH_ADMIN_TOKEN'));
new FpmRuntime()->run(App::builder(App::database(), $tokens)->build());
