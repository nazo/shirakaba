<?php

declare(strict_types=1);

namespace Shirakaba\Template\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Testing\TestClient;
use Shirakaba\Template\Html;
use Shirakaba\Template\Internal\CheckContext;
use Shirakaba\Template\Internal\HtmlAnalyzer;
use Shirakaba\Template\Internal\HtmlContext;
use Shirakaba\Template\Internal\Parser;
use Shirakaba\Template\Internal\Renderer;
use Shirakaba\Template\Page;
use Shirakaba\Template\TemplateChecker;
use Shirakaba\Template\TemplateDirectory;
use Shirakaba\Template\TemplateError;
use Shirakaba\Template\Templates;
use Shirakaba\Template\Tests\Fixtures\Profile;

/**
 * HTML templates escape each value for where it stands in the markup and refuse values where
 * no escape is safe (design/12-mail-and-templates.md).
 */
#[CoversClass(HtmlContext::class)]
#[CoversClass(HtmlAnalyzer::class)]
#[CoversClass(Parser::class)]
#[CoversClass(Renderer::class)]
#[CoversClass(CheckContext::class)]
#[CoversClass(TemplateChecker::class)]
#[CoversClass(Templates::class)]
#[CoversClass(Page::class)]
final class HtmlTemplatesTest extends TestCase
{
    /** @var list<string> */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            self::remove($directory);
        }
    }

    public function testEscapesForElementContentAttributesAndUrls(): void
    {
        $html = $this->render(
            ['p.html' => '<p title="{{ name }}" class=\'{{ name }}\'>{{ name }}</p><a href="{{ url }}">x</a><a href="/search?q={{ name }}">s</a>'],
            'p.html',
            new Profile('"Ann" <b>&\'', 'https://example.com/a?b=1&c=2'),
        );

        self::assertSame(
            '<p title="&quot;Ann&quot; &lt;b&gt;&amp;&apos;" class=\'&quot;Ann&quot; &lt;b&gt;&amp;&apos;\'>&quot;Ann&quot; &lt;b&gt;&amp;&apos;</p>'
                . '<a href="https://example.com/a?b=1&amp;c=2">x</a>'
                . '<a href="/search?q=%22Ann%22%20%3Cb%3E%26%27">s</a>',
            $html,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function urls(): iterable
    {
        yield 'https' => ['https://example.com/', 'https://example.com/'];
        yield 'relative path' => ['/users/1', '/users/1'];
        yield 'relative with a colon later' => ['/a:b', '/a:b'];
        yield 'fragment' => ['#top', '#top'];
        yield 'protocol-relative' => ['//cdn.example.com/x.js', '//cdn.example.com/x.js'];
        yield 'mailto' => ['mailto:ann@example.com', 'mailto:ann@example.com'];
        yield 'tel' => ['TEL:+81-3-0000-0000', 'TEL:+81-3-0000-0000'];
        yield 'javascript' => ['javascript:alert(1)', 'about:invalid#unsafe-url'];
        yield 'javascript in capitals' => ['JavaScript:alert(1)', 'about:invalid#unsafe-url'];
        yield 'javascript after spaces' => [" \x01 javascript:alert(1)", 'about:invalid#unsafe-url'];
        yield 'javascript with a tab' => ["java\tscript:alert(1)", 'about:invalid#unsafe-url'];
        yield 'data' => ['data:text/html,<script>alert(1)</script>', 'about:invalid#unsafe-url'];
        yield 'vbscript' => ['vbscript:msgbox', 'about:invalid#unsafe-url'];
    }

    #[DataProvider('urls')]
    public function testUrlAttributesKeepOnlySafeSchemes(string $url, string $expected): void
    {
        $html = $this->render(['p.html' => '<a href="{{ url }}">x</a><form action="{{ url }}"></form>'], 'p.html', new Profile('a', $url));

        $escaped = htmlspecialchars($expected, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        self::assertSame(sprintf('<a href="%s">x</a><form action="%s"></form>', $escaped, $escaped), $html);
    }

    public function testTitleAndTextareaAreText(): void
    {
        $html = $this->render(['p.html' => '<title>{{ name }}</title><textarea>{{ name }}</textarea>'], 'p.html', new Profile('</title><script>'));

        self::assertSame('<title>&lt;/title&gt;&lt;script&gt;</title><textarea>&lt;/title&gt;&lt;script&gt;</textarea>', $html);
    }

    public function testValuesAfterScriptsCommentsAndDeclarationsAreText(): void
    {
        $html = $this->render(
            ['p.html' => "<!DOCTYPE html>\n<!-- a <b -->\n<script>if (a < b) { x = '<p>'; }</script>\n<style>p > a { color: red }</style>\n<p>{{ name }}</p>"],
            'p.html',
            new Profile('<i>'),
        );

        self::assertStringEndsWith('<p>&lt;i&gt;</p>', $html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedPlaces(): iterable
    {
        yield 'tag name' => ['<{{ name }}>', 'not inside a tag'];
        yield 'attribute name' => ['<a {{ name }}="x">a</a>', 'not inside a tag'];
        yield 'unquoted value' => ['<a href={{ url }}>a</a>', 'must be quoted'];
        yield 'event handler' => ['<a onclick="go(\'{{ name }}\')">a</a>', 'event handler "onclick"'];
        yield 'style attribute' => ['<p style="color: {{ name }}">a</p>', 'style attribute'];
        yield 'srcset' => ['<img srcset="{{ url }} 2x">', 'srcset'];
        yield 'script' => ['<script>var name = "{{ name }}";</script>', 'inside <script>'];
        yield 'style element' => ['<style>p { content: "{{ name }}" }</style>', 'inside <style>'];
        yield 'comment' => ['<!-- {{ name }} -->', 'HTML comment'];
    }

    #[DataProvider('refusedPlaces')]
    public function testRefusesValuesWhereNoEscapeIsSafe(string $source, string $message): void
    {
        $this->expectException(TemplateError::class);
        $this->expectExceptionMessage($message);
        Parser::parse('p.html', $source, true);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unbalancedMarkup(): iterable
    {
        yield 'if opens an attribute' => ['<a {% if admin %}href="{% endif %}x">a</a>', 'Each branch of {% if %} must leave the markup as it found it'];
        yield 'else closes differently' => ['{% if admin %}<b>{% else %}<i{% endif %}>', 'Each branch of {% if %}'];
        yield 'for opens a tag' => ['{% for f in friends %}<a href="{% endfor %}', 'The body of {% for %}'];
        yield 'template ends in a tag' => ['<a href="{{ url }}', 'The template ends in the value of "href"'];
        yield 'template ends in a comment' => ['<!-- x', 'The template ends in a comment'];
        yield 'include in a tag' => ['<a {% include "x" %}>', '{% include %} stands in element content'];
        yield 'if chooses the attribute' => ['<a {% if admin %}href{% else %}title{% endif %}="{{ url }}">a</a>', 'Each branch of {% if %}'];
        yield 'if writes the start of a url' => ['<a href="{% if admin %}/x{% endif %}{{ url }}">a</a>', 'Each branch of {% if %}'];
        yield 'for else opens a tag' => ['{% for f in friends %}x{% else %}<b{% endfor %}>', 'The {% else %} of {% for %}'];
    }

    #[DataProvider('unbalancedMarkup')]
    public function testBranchesLeaveTheMarkupAsTheyFoundIt(string $source, string $message): void
    {
        $this->expectException(TemplateError::class);
        $this->expectExceptionMessage($message);
        Parser::parse('p.html', $source, true);
    }

    public function testBalancedBranchesMayChangeAttributes(): void
    {
        $html = $this->render(
            ['p.html' => '<a{% if admin %} class="admin"{% endif %} href="{{ url }}">{% for f in friends %}<b>{{ f.name }}</b>{% else %}none{% endfor %}</a>'],
            'p.html',
            new Profile('a', '/x', admin: true, friends: [new Profile('<b>')]),
        );

        self::assertSame('<a class="admin" href="/x"><b>&lt;b&gt;</b></a>', $html);
    }

    public function testAValueAfterTheStartOfAUrlIsPercentEncoded(): void
    {
        self::assertSame(
            '<a href="about:invalid#unsafe-url%3Cx%3E">x</a><a href="/p/a%2Fb%3Fc%20%22d%22">y</a>',
            $this->render(
                ['p.html' => '<a href="{{ url }}{{ name }}">x</a>{% for f in friends %}<a href="/p/{{ f.name }}">y</a>{% endfor %}'],
                'p.html',
                new Profile('<x>', 'javascript:', friends: [new Profile('a/b?c "d"')]),
            ),
        );
    }

    public function testNestedLoopsSeeOuterItemsAndTheirPosition(): void
    {
        $html = $this->render(
            [
                'p.html' => '{% for f in friends %}{% for g in f.friends %}[{{ f.name }}/{{ g.name }}{% if loop.first %} first{% endif %}{% if loop.last %} last{% endif %}]{% endfor %}{% endfor %}',
            ],
            'p.html',
            new Profile('a', friends: [new Profile('A', friends: [new Profile('1'), new Profile('2'), new Profile('3')])]),
        );

        self::assertSame('[A/1 first][A/2][A/3 last]', $html);
    }

    public function testHtmlIsPrintedInContentAndRefusedInAttributes(): void
    {
        $files = ['p.html' => '<div>{{ bio }}</div>', 'q.html' => '<div title="{{ bio }}"></div>'];

        self::assertSame('<div><em>hi</em></div>', $this->render($files, 'p.html', new Profile('a', bio: new Html('<em>hi</em>'))));

        $this->expectException(TemplateError::class);
        $this->expectExceptionMessage('can be printed only in element content');
        $this->render($files, 'q.html', new Profile('a', bio: new Html('<em>hi</em>')));
    }

    public function testIncludesRenderWithTheDataOrAnObjectAtAPath(): void
    {
        $html = $this->render(
            [
                'page.html' => '{% layout "layout" %}<h1>{{ name }}</h1>{% for f in friends %}{% include "card" with f %}{% endfor %}{% include "footer" %}',
                'layout.html' => '<main>{{ content }}</main>',
                'card.html' => '<a href="{{ url }}">{{ name }}</a>',
                'footer.html' => '<footer>{{ name }}</footer>',
                'footer.txt' => 'text footer',
            ],
            'page.html',
            new Profile('Ann', friends: [new Profile('Bob', 'javascript:x'), new Profile('<Cy>', '/cy')]),
        );

        self::assertSame(
            '<main><h1>Ann</h1><a href="about:invalid#unsafe-url">Bob</a><a href="/cy">&lt;Cy&gt;</a><footer>Ann</footer></main>',
            $html,
        );
    }

    public function testIncludesInTextTemplatesStayText(): void
    {
        self::assertSame('Hi <Ann>', $this->render(
            ['a.txt' => 'Hi {% include "b" %}', 'b.txt' => '{{ name }}', 'b.html' => '<b>'],
            'a.txt',
            new Profile('<Ann>'),
        ));
    }

    public function testIncludeErrors(): void
    {
        foreach ([
            [['a.html' => '{% include "a" %}'], 'Includes nest deeper than 32 templates'],
            [['a.html' => '{% include "b" with name %}', 'b.html' => 'x'], 'name is string; {% include %} renders with an object.'],
            [['a.html' => '{% include "missing" %}'], 'There is no template "missing.html"'],
        ] as [$files, $message]) {
            try {
                $this->render($files, 'a.html', new Profile('a'));
                self::fail($message);
            } catch (TemplateError $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testCheckerFollowsIncludesAndHtmlPlacement(): void
    {
        $directory = $this->directory([
            'p.html' => "<p title=\"{{ bio }}\">{{ bio }}</p>\n{% for f in friends %}{% include \"card\" with f %}{% endfor %}{% include \"missing\" %}{% include \"card\" with name %}",
            'card.html' => '<a href="{{ url }}">{{ nmae }}</a>',
        ]);

        $problems = new TemplateChecker(new TemplateDirectory($directory))->check(['p' => Profile::class]);

        self::assertSame(
            [
                'p.html:1:11: bio may be Shirakaba\Template\Html, which an attribute cannot hold; print string, int, Stringable.',
                'p.html:1:22: bio may be null, which an HTML template cannot print; print string, int, Stringable or Html.',
                'card.html:1:21: nmae does not exist: Shirakaba\Template\Tests\Fixtures\Profile has no property "nmae".',
                'p.html:2:62: There is no template "missing.html" to include.',
                'p.html:2:85: name may be string; {% include %} renders with an object.',
            ],
            $problems,
        );
    }

    public function testPagesAreServedAsHtml(): void
    {
        $directory = $this->directory(['page.html' => '<h1>{{ name }}</h1>', 'page.txt' => '{{ name }}']);
        $templates = new Templates(new TemplateDirectory($directory));
        $app = new AppBuilder();
        $app->get('/page', static fn (): Page => Page::render($templates, 'page.html', new Profile('<Ann>')))->public();
        $app->post('/page', static fn (): Page => Page::fromHtml(new Html('<p>made</p>'), 201))->public();

        $client = new TestClient($app->build());
        $response = $client->get('/page');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertSame('<h1>&lt;Ann&gt;</h1>', (string) $response->getBody());
        self::assertSame(201, $client->post('/page')->getStatusCode());
        self::assertSame('text/html', Page::describeResponse()->contentType);
        self::assertSame([Page::class], ($app->describe()->routes[0] ?? null)?->responses);

        $this->expectException(TemplateError::class);
        $this->expectExceptionMessage('"page.txt" is not an HTML template');
        Page::render($templates, 'page.txt', new Profile('a'));
    }

    /**
     * @param array<string, string> $files
     */
    private function render(array $files, string $name, object $data): string
    {
        return new Templates(new TemplateDirectory($this->directory($files)))->render($name, $data);
    }

    /**
     * @param array<string, string> $files
     */
    private function directory(array $files): string
    {
        $directory = sys_get_temp_dir() . '/shirakaba-html-templates-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $this->directories[] = $directory;
        foreach ($files as $file => $source) {
            file_put_contents($directory . '/' . $file, $source);
        }

        return $directory;
    }

    private static function remove(string $directory): void
    {
        $entries = scandir($directory);
        foreach ($entries === false ? [] : $entries as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                unlink($directory . '/' . $entry);
            }
        }
        rmdir($directory);
    }
}
