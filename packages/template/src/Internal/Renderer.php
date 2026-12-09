<?php

declare(strict_types=1);

namespace Shirakaba\Template\Internal;

use Closure;
use ReflectionProperty;
use Shirakaba\Template\Html;
use Shirakaba\Template\TemplateError;
use Stringable;

/**
 * Renders a parsed template. Values come from the public properties of the data object and of
 * nested objects; printable values are string, int, Stringable and, in HTML, Html (design/12-mail-and-templates.md).
 * It keeps nothing between renders.
 *
 * @internal
 */
final readonly class Renderer
{
    /** How deep includes may nest, which also stops a template that includes itself for ever. */
    private const int MAX_DEPTH = 32;

    /**
     * @param array<string, mixed> $locals names bound by for blocks and layouts
     * @param (Closure(string): Parsed)|null $include loads an included template by its name with extension
     * @throws TemplateError
     */
    public static function render(Parsed $template, object $data, array $locals = [], ?Closure $include = null, int $depth = 0): string
    {
        return new self($template, $data, $include, $depth)->nodes($template->nodes, $locals);
    }

    /**
     * @param (Closure(string): Parsed)|null $include
     */
    private function __construct(
        private Parsed $template,
        private object $data,
        private ?Closure $include,
        private int $depth,
    ) {}

    /**
     * @param list<Node> $nodes
     * @param array<string, mixed> $locals
     * @throws TemplateError
     */
    private function nodes(array $nodes, array $locals): string
    {
        $out = '';
        foreach ($nodes as $node) {
            $out .= match (true) {
                $node instanceof TextNode => $node->text,
                $node instanceof PrintNode => $this->print($node, $this->value($node->path, $locals)),
                $node instanceof IncludeNode => $this->includeNode($node, $locals),
                $node instanceof IfNode => $this->ifNode($node, $locals),
                $node instanceof ForNode => $this->forNode($node, $locals),
                default => throw new TemplateError(sprintf('Unknown node %s.', $node::class), $this->template->name),
            };
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $locals
     * @throws TemplateError
     */
    private function ifNode(IfNode $node, array $locals): string
    {
        foreach ($node->branches as [$condition, $body]) {
            if ($this->test($condition->path, $this->value($condition->path, $locals)) !== $condition->negated) {
                return $this->nodes($body, $locals);
            }
        }

        return $this->nodes($node->else, $locals);
    }

    /**
     * @param array<string, mixed> $locals
     * @throws TemplateError
     */
    private function forNode(ForNode $node, array $locals): string
    {
        $list = $this->value($node->list, $locals);
        if (!is_array($list) || !array_is_list($list)) {
            throw $this->error($node->list, sprintf('%s is %s; {%% for %%} iterates over lists.', $node->list->toString(), get_debug_type($list)));
        }
        if ($list === []) {
            return $this->nodes($node->else, $locals);
        }
        $out = '';
        $last = count($list) - 1;
        foreach ($list as $index => $item) {
            $out .= $this->nodes($node->body, [...$locals, $node->variable => $item, 'loop' => new Loop($index + 1, $index === 0, $index === $last)]);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $locals
     * @throws TemplateError
     */
    private function includeNode(IncludeNode $node, array $locals): string
    {
        if ($this->include === null) {
            throw new TemplateError(
                '{% include %} needs the template to be rendered through Templates.',
                $this->template->name,
                $node->at->line,
                $node->at->column,
            );
        }
        if ($this->depth >= self::MAX_DEPTH) {
            throw new TemplateError(
                sprintf('Includes nest deeper than %d templates; a template probably includes itself.', self::MAX_DEPTH),
                $this->template->name,
                $node->at->line,
                $node->at->column,
            );
        }
        $data = $this->data;
        if ($node->with !== null) {
            $data = $this->value($node->with, $locals);
            if (!is_object($data)) {
                throw $this->error($node->with, sprintf('%s is %s; {%% include %%} renders with an object.', $node->with->toString(), get_debug_type($data)));
            }
        }
        $name = $node->name . substr($this->template->name, (int) strrpos($this->template->name, '.'));

        return self::render(($this->include)($name), $data, [], $this->include, $this->depth + 1);
    }

    /**
     * @param array<string, mixed> $locals
     * @throws TemplateError
     */
    private function value(Path $path, array $locals): mixed
    {
        [$first] = $path->segments;
        if (array_key_exists($first, $locals)) {
            $value = $locals[$first];
        } else {
            $value = $this->property($this->data, $first, $path, $first);
        }
        $walked = $first;
        foreach (array_slice($path->segments, 1) as $segment) {
            if (!is_object($value)) {
                throw $this->error($path, sprintf('%s is %s, which has no property "%s".', $walked, get_debug_type($value), $segment));
            }
            $value = $this->property($value, $segment, $path, $walked . '.' . $segment);
            $walked .= '.' . $segment;
        }

        return $value;
    }

    /**
     * @throws TemplateError
     */
    private function property(object $object, string $name, Path $path, string $walked): mixed
    {
        if (!property_exists($object, $name)) {
            throw $this->error($path, sprintf('%s does not exist: %s has no property "%s".', $walked, $object::class, $name));
        }
        $property = new ReflectionProperty($object, $name);
        if (!$property->isPublic() || $property->isStatic()) {
            throw $this->error($path, sprintf('%s is not a public property of %s.', $walked, $object::class));
        }
        if (!$property->isInitialized($object)) {
            throw $this->error($path, sprintf('%s is not initialized.', $walked));
        }

        return $property->getValue($object);
    }

    /**
     * @throws TemplateError
     */
    private function print(PrintNode $node, mixed $value): string
    {
        $path = $node->path;
        if ($value instanceof Html) {
            if ($node->escape !== Escape::Text) {
                throw $this->error($path, sprintf(
                    '%s is Html, which %s.',
                    $path->toString(),
                    $this->template->html ? 'can be printed only in element content, not in an attribute' : 'a text template cannot print',
                ));
            }

            return $value->markup;
        }
        $text = match (true) {
            is_string($value) => $value,
            is_int($value) => (string) $value,
            $value instanceof Stringable => (string) $value,
            default => throw $this->error($path, sprintf(
                '%s is %s; templates print string, int, Stringable and Html, so format other values in PHP.',
                $path->toString(),
                get_debug_type($value),
            )),
        };

        return match ($node->escape) {
            Escape::Raw => $text,
            Escape::Text, Escape::Attribute => self::html($text),
            Escape::Url => self::html(self::safeUrl($text)),
            Escape::UrlPart => self::html(rawurlencode($text)),
        };
    }

    private static function html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /**
     * The URL, or a harmless one when its scheme could run code (javascript:, data:, vbscript:,
     * anything but http, https, mailto and tel). Browsers ignore leading spaces and control
     * characters and remove tabs and line breaks before reading the scheme, so this does too.
     */
    private static function safeUrl(string $url): string
    {
        $read = (string) preg_replace('/[\t\n\r]/', '', ltrim($url, "\x00..\x20"));
        if (preg_match('/\A([^\/?#]*?):/', $read, $match) === 1 && !in_array(strtolower($match[1]), ['http', 'https', 'mailto', 'tel'], true)) {
            return 'about:invalid#unsafe-url';
        }

        return $url;
    }

    /**
     * @throws TemplateError
     */
    private function test(Path $path, mixed $value): bool
    {
        return match (true) {
            is_bool($value) => $value,
            $value === null => false,
            is_string($value) => $value !== '',
            is_array($value) && array_is_list($value) => $value !== [],
            default => throw $this->error($path, sprintf(
                '%s is %s; conditions test booleans, strings, lists and null.',
                $path->toString(),
                get_debug_type($value),
            )),
        };
    }

    private function error(Path $path, string $message): TemplateError
    {
        return new TemplateError($message, $this->template->name, $path->at->line, $path->at->column);
    }
}
