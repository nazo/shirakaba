<?php

declare(strict_types=1);

namespace Shirakaba\Template\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shirakaba\Template\Internal\Escape;
use Shirakaba\Template\Internal\HtmlContext;

/**
 * Where a value printed after some markup stands, and how it is escaped there
 * (design/12-mail-and-templates.md).
 */
#[CoversClass(HtmlContext::class)]
final class HtmlContextTest extends TestCase
{
    /**
     * @return iterable<string, array{string, Escape|string}> markup before the value, and its escape or part of the refusal
     */
    public static function places(): iterable
    {
        yield 'start' => ['', Escape::Text];
        yield 'element content' => ['<p class="x">', Escape::Text];
        yield 'after an end tag' => ['<p></p>', Escape::Text];
        yield 'a "<" that starts no tag' => ['a < b and a <1 title="', Escape::Text];
        yield 'a "<" and a space' => ['< a href="', Escape::Text];
        yield 'quoted attribute' => ['<p title="', Escape::Attribute];
        yield 'single-quoted attribute' => ["<p title='", Escape::Attribute];
        yield 'second attribute' => ['<a href="/x" title="', Escape::Attribute];
        yield 'attribute after a single-quoted one' => ["<a title='x' href=\"", Escape::Url];
        yield 'url attribute' => ['<a href="', Escape::Url];
        yield 'url attribute in single quotes' => ["<img src='", Escape::Url];
        yield 'url attribute in capitals' => ['<A HREF="', Escape::Url];
        yield 'url attribute with spaces around "="' => ['<a href = "', Escape::Url];
        yield 'url attribute after a tab' => ["<a\thref=\"", Escape::Url];
        yield 'url attribute after a line feed' => ["<a\nhref=\"", Escape::Url];
        yield 'url attribute after a carriage return' => ["<a\rhref=\"", Escape::Url];
        yield 'url attribute after a form feed' => ["<a\fhref=\"", Escape::Url];
        yield 'url attribute after a slash' => ['<a/href="', Escape::Url];
        yield 'url attribute after a valueless one' => ['<input disabled formaction="', Escape::Url];
        yield 'url attribute after a valueless one and a space' => ['<input disabled  formaction="', Escape::Url];
        yield 'later in a url attribute' => ['<a href="/search?q=', Escape::UrlPart];
        yield 'title' => ['<title>', Escape::Text];
        yield 'title in capitals' => ['<TITLE>', Escape::Text];
        yield 'markup inside textarea is text' => ['<textarea><a href="', Escape::Text];
        yield 'after textarea' => ['<textarea><a href="</textarea>', Escape::Text];
        yield 'after a comment' => ['<!-- <a href=" -->', Escape::Text];
        yield 'after an empty comment' => ['<!---->', Escape::Text];
        yield 'after a doctype' => ['<!DOCTYPE html>', Escape::Text];
        yield 'after a processing instruction' => ['<?xml version="1.0"?>', Escape::Text];
        yield 'after a script' => ['<script>if (a < b) { x = "<p title=\'"; }</script>', Escape::Text];
        yield 'after an empty script' => ['<script></script>', Escape::Text];
        yield 'after a script ended in capitals' => ['<script>x</SCRIPT>', Escape::Text];
        yield 'after a style' => ['<style>p > a { color: red }</style>', Escape::Text];
        yield 'inside a tag name' => ['<p', 'not inside a tag'];
        yield 'after "<"' => ['<', 'not inside a tag'];
        yield 'between attributes' => ['<p ', 'not inside a tag'];
        yield 'in an attribute name' => ['<p da', 'not inside a tag'];
        yield 'after an attribute name' => ['<p data ', 'not inside a tag'];
        yield 'in an end tag' => ['</', 'not inside a tag'];
        yield 'after "="' => ['<a href=', 'the attribute "href" must be quoted'];
        yield 'in an unquoted value' => ['<a href=/x', 'the attribute "href" must be quoted'];
        yield 'event handler' => ['<a onclick="', 'event handler "onclick"'];
        yield 'event handler in capitals' => ['<a ONCLICK="', 'event handler "onclick"'];
        yield 'event handler in capitals after a valueless attribute' => ['<input disabled ONCLICK="', 'event handler "onclick"'];
        yield 'event handler after a single-quoted value' => ["<b title='x' onclick=\"", 'event handler "onclick"'];
        yield 'style attribute' => ['<p style="', 'style attribute'];
        yield 'srcset' => ['<img srcset="', '"srcset"'];
        yield 'imagesrcset' => ['<link imagesrcset="', '"imagesrcset"'];
        yield 'script' => ['<script>', 'inside <script>'];
        yield 'script in capitals' => ['<SCRIPT>', 'inside <script>'];
        yield 'script with attributes' => ['<script type="module">', 'inside <script>'];
        yield 'script containing another end tag' => ['<script>a = 1 </b> + "', 'inside <script>'];
        yield 'style' => ['<style>', 'inside <style>'];
        yield 'noscript' => ['<noscript>', 'inside <noscript>'];
        yield 'comment' => ['<!-- ', 'HTML comment'];
        yield 'a comment that has not ended' => ['<!-- a -- b ->', 'HTML comment'];
        yield 'declaration' => ['<!DOCTYPE ', 'markup declaration'];
    }

    #[DataProvider('places')]
    public function testDecidesTheEscapeFromTheMarkup(string $before, Escape|string $expected): void
    {
        $escape = HtmlContext::start()->advance($before)->escape();

        if ($expected instanceof Escape) {
            self::assertSame($expected, $escape);
        } else {
            self::assertIsString($escape);
            self::assertStringContainsString($expected, $escape);
        }
    }

    public function testMarkupSplitAcrossPiecesReadsAsAWhole(): void
    {
        $context = HtmlContext::start()->advance('<a hr')->advance('ef="');

        self::assertSame(Escape::Url, $context->escape());
        self::assertSame(Escape::UrlPart, $context->afterPrint()->escape());
        self::assertSame(Escape::Attribute, HtmlContext::start()->advance('<p title="')->afterPrint()->escape());
    }

    public function testComparesWhatDecidesLaterEscapes(): void
    {
        $tag = HtmlContext::start()->advance('<a');

        self::assertTrue($tag->equals($tag->advance(' class="x"')), 'Between a tag name and its attributes is one place.');
        self::assertTrue($tag->equals($tag->advance(' ')));
        self::assertFalse($tag->equals(HtmlContext::start()->advance('<b')), 'Another element.');
        self::assertFalse($tag->advance(' href')->equals($tag->advance(' title')), 'Another attribute name.');
        self::assertFalse($tag->advance(' href=')->equals($tag->advance(' title=')), 'Another attribute before its value.');
        self::assertFalse(
            $tag->advance(' href="')->equals($tag->advance(' href="/')),
            'The start of a URL and the rest of it are escaped differently.',
        );
        self::assertTrue($tag->advance(' title="a')->equals($tag->advance(' title="ab')));
        self::assertTrue(HtmlContext::start()->equals(HtmlContext::start()->advance('<p>text</p>')));
    }
}
