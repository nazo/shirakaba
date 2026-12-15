<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports changes to fields a policy guards made on a resource that did not come through that
 * policy (design/09-security.md). `#[Guards('status')]` on CancelOrder says only code that went
 * through CancelOrder changes the status of its resource, the class its find() returns. An
 * `Entities::change()` that sets the field must take the entity from a parameter with
 * `#[Authorize(CancelOrder::class)]`, from the resource of a `Permit<Order, CancelOrder>`, or from a
 * variable assigned one in the same function or a function around it; an `Entities::patch()` needs
 * such a permit in scope. A handler that loads the order itself and cancels it is reported.
 *
 * @implements Rule<CollectedDataNode>
 */
final readonly class GuardedFieldRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        /** @var array<string, array<string, list<string>>> $guards resource => field => policies */
        $guards = [];
        foreach ($node->get(GuardCollector::class) as $collected) {
            foreach ($collected as [$policy, $resources, $fields]) {
                foreach ($resources as $resource) {
                    foreach ($fields as $field) {
                        $guards[strtolower($resource)][$field][] = $policy;
                    }
                }
            }
        }
        if ($guards === []) {
            return [];
        }
        $functions = $node->get(FunctionCollector::class);
        $values = $node->get(AuthorizedValueCollector::class);
        $errors = [];
        foreach ($node->get(GuardedChangeCollector::class) as $file => $changes) {
            foreach ($changes as [$line, $classes, $fields, $variable, $policies]) {
                if ($variable !== null) {
                    array_push($policies, ...self::policiesOf($variable, $line, $functions[$file] ?? [], $values[$file] ?? []));
                }
                foreach ($classes as $class) {
                    foreach ($fields as $field) {
                        $required = $guards[strtolower($class)][$field] ?? [];
                        if ($required === [] || array_intersect($required, $policies) !== []) {
                            continue;
                        }
                        $errors[] = RuleErrorBuilder::message(sprintf(
                            'This changes %s of %s, which only %s may change (#[Guards]), on an entity that did not come through %s; take it from #[Authorize(%s::class)] or from the resource of a Permit of that policy.',
                            $field,
                            $class,
                            implode(' or ', $required),
                            count($required) === 1 ? 'that policy' : 'one of them',
                            self::short($required[0]),
                        ))
                            ->identifier('shirakaba.guardedField')
                            ->tip('See vendor/shirakaba/docs/fixes/shirakaba.guardedField.md')
                            ->file($file)
                            ->line($line)
                            ->build();
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * The policies of the authorized values a variable holds in the functions around a line.
     *
     * @param list<array{int, int, ?string}> $functions
     * @param list<list<array{int, string, list<string>}>> $values
     * @return list<string>
     */
    private static function policiesOf(string $variable, int $line, array $functions, array $values): array
    {
        $policies = [];
        foreach ($values as $entries) {
            foreach ($entries as [$at, $name, $found]) {
                // The value counts where the function it belongs to also surrounds the change, so
                // a closure sees its own values and those of the functions around it, not a sibling's.
                $owner = self::innermost($functions, $at);
                if ($name === $variable && $at <= $line && ($owner === null || $owner[0] <= $line && $line <= $owner[1])) {
                    array_push($policies, ...$found);
                }
            }
        }

        return $policies;
    }

    /**
     * @param list<array{int, int, ?string}> $functions
     * @return array{int, int, ?string}|null
     */
    private static function innermost(array $functions, int $line): ?array
    {
        $best = null;
        foreach ($functions as $function) {
            if ($function[0] <= $line && $line <= $function[1] && ($best === null || ($function[1] - $function[0]) < ($best[1] - $best[0]))) {
                $best = $function;
            }
        }

        return $best;
    }

    private static function short(string $class): string
    {
        $separator = strrpos($class, '\\');

        return $separator === false ? $class : substr($class, $separator + 1);
    }
}
