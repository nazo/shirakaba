<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Shirakaba\PHPStan\Internal\PackageSource;

/** @implements Rule<FuncCall> */
final readonly class NoAmbientRandomnessRule implements Rule
{
    private const array FUNCTIONS = [
        'random_bytes',
        'random_int',
        'rand',
        'mt_rand',
        'srand',
        'mt_srand',
        'shuffle',
        'str_shuffle',
        'array_rand',
        'uniqid',
        'openssl_random_pseudo_bytes',
        'lcg_value',
    ];

    public function __construct(private PackageSource $source) {}

    public function getNodeType(): string
    {
        return FuncCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Node\Name || !$this->source->contains($scope)) {
            return [];
        }
        $name = strtolower($node->name->toString());
        if (!in_array($name, self::FUNCTIONS, true)) {
            return [];
        }

        return [RuleErrorBuilder::message($name . '() uses ambient randomness. Inject Random\Randomizer instead.')
            ->identifier('shirakaba.ambientRandomness')
            ->tip('See vendor/shirakaba/docs/fixes/shirakaba.ambientRandomness.md')
            ->build()];
    }
}
