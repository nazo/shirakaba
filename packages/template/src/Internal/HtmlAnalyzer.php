<?php

declare(strict_types=1);

namespace Shirakaba\Template\Internal;

use Shirakaba\Template\TemplateError;

/**
 * Follows the markup of an HTML template from its first byte to its last and decides how each
 * printed value is escaped (design/12-mail-and-templates.md). A value printed where no escape
 * makes it safe (inside a tag, an unquoted attribute value, an event handler, a style attribute,
 * a comment, <script> or <style>) is a parse error. The branches of an if, and the body of a for,
 * must leave the markup where they found it, and a template must end in element content, so the
 * context of every value is known without rendering.
 *
 * @internal
 */
final readonly class HtmlAnalyzer
{
    private function __construct(
        private string $name,
    ) {}

    /**
     * @param list<Node> $nodes
     * @return list<Node> the nodes with the escape of every print decided
     * @throws TemplateError
     */
    public static function annotate(string $name, array $nodes): array
    {
        $analyzer = new self($name);
        [$annotated, $end] = $analyzer->walk($nodes, HtmlContext::start());
        if ($end->state !== HtmlContext::TEXT) {
            throw new TemplateError(sprintf('The template ends in %s; close every tag, quote and comment it opens.', self::describe($end)), $name, 0, 0);
        }

        return $annotated;
    }

    /**
     * @param list<Node> $nodes
     * @return array{list<Node>, HtmlContext}
     * @throws TemplateError
     */
    private function walk(array $nodes, HtmlContext $context): array
    {
        $out = [];
        foreach ($nodes as $node) {
            if ($node instanceof TextNode) {
                $context = $context->advance($node->text);
                $out[] = $node;
            } elseif ($node instanceof PrintNode) {
                $escape = $context->escape();
                if (is_string($escape)) {
                    throw $this->error($node->path->at, sprintf('{{ %s }}: %s.', $node->path->toString(), $escape));
                }
                $out[] = new PrintNode($node->path, $escape);
                $context = $context->afterPrint();
            } elseif ($node instanceof IfNode) {
                $branches = [];
                foreach ($node->branches as [$condition, $body]) {
                    [$annotated, $end] = $this->walk($body, $context);
                    $this->sameContext($context, $end, $condition->path->at, 'Each branch of {% if %}');
                    $branches[] = [$condition, $annotated];
                }
                [$else, $end] = $this->walk($node->else, $context);
                $this->sameContext($context, $end, $node->branches[0][0]->path->at, 'Each branch of {% if %}');
                $out[] = new IfNode($branches, $else);
            } elseif ($node instanceof ForNode) {
                [$body, $end] = $this->walk($node->body, $context);
                $this->sameContext($context, $end, $node->list->at, 'The body of {% for %}');
                [$else, $end] = $this->walk($node->else, $context);
                $this->sameContext($context, $end, $node->list->at, 'The {% else %} of {% for %}');
                $out[] = new ForNode($node->variable, $node->list, $body, $else);
            } elseif ($node instanceof IncludeNode) {
                if ($context->state !== HtmlContext::TEXT) {
                    throw $this->error($node->at, sprintf('{%% include %%} stands in element content, not in %s.', self::describe($context)));
                }
                $out[] = $node;
            } else {
                $out[] = $node;
            }
        }

        return [$out, $context];
    }

    /**
     * @throws TemplateError
     */
    private function sameContext(HtmlContext $start, HtmlContext $end, Position $at, string $what): void
    {
        if (!$start->equals($end)) {
            throw $this->error($at, sprintf(
                '%s must leave the markup as it found it: it starts in %s and ends in %s. Open and close tags, quotes and comments in the same branch.',
                $what,
                self::describe($start),
                self::describe($end),
            ));
        }
    }

    private static function describe(HtmlContext $context): string
    {
        return match ($context->state) {
            HtmlContext::TEXT => 'element content',
            HtmlContext::RAW_TEXT, HtmlContext::RCDATA => sprintf('the content of <%s>', $context->tag),
            HtmlContext::DOUBLE_QUOTED, HtmlContext::SINGLE_QUOTED, HtmlContext::UNQUOTED => sprintf('the value of "%s"', $context->attribute),
            HtmlContext::COMMENT => 'a comment',
            default => $context->tag === '' ? 'a tag' : sprintf('the tag <%s>', $context->tag),
        };
    }

    private function error(Position $at, string $message): TemplateError
    {
        return new TemplateError($message, $this->name, $at->line, $at->column);
    }
}
