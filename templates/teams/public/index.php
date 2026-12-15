<?php

declare(strict_types=1);

use Shirakaba\Core\Config\Env;
use Shirakaba\Runtime\Fpm\FpmRuntime;
use Teams\App;
use Teams\Tokens;
use Teams\Wiring;

require dirname(__DIR__) . '/vendor/autoload.php';

$env = Env::fromProcess();
$tokens = new Tokens($env->secret('NORTH_TOKEN'), $env->secret('SOUTH_TOKEN'), $env->secret('NORTH_ADMIN_TOKEN'));
new FpmRuntime()->run(App::builder(Wiring::database(), $tokens)->build());
