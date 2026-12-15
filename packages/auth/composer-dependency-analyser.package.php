<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;

// Exceptions to the checks of tools/monorepo/bin/test-standalone for this package.
return static function (Configuration $config): void {
    // PermitTypesTest asserts inferred types; PHPStan ships the function inside phpstan.phar.
    $config->ignoreUnknownFunctions(['PHPStan\Testing\assertType']);
};
