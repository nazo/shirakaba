<?php

declare(strict_types=1);

namespace Shirakaba\Template;

use Psr\Http\Message\ResponseInterface;
use Shirakaba\Core\Description\DescribesResponse;
use Shirakaba\Core\Description\ResponseDescription;
use Shirakaba\Core\Description\ScalarType;
use Shirakaba\Core\Http\ResponseContext;
use Shirakaba\Core\Http\ResponseValue;

/**
 * An HTML page rendered from an `.html` template (design/12-mail-and-templates.md):
 *
 *     public function show(#[Path] int $id, #[Db] Users $users): Page
 *     {
 *         return Page::render($this->templates, 'users/show.html', new UserPage($users->get($id)));
 *     }
 *
 * A page is built only from a template or from Html the application vouches for, so a handler
 * cannot return unescaped markup by accident. It is sent as `text/html; charset=utf-8` with
 * `X-Content-Type-Options: nosniff`.
 */
final readonly class Page implements ResponseValue, DescribesResponse
{
    private function __construct(
        public string $html,
        /** Null for the route's declared success status, or 200. */
        public ?int $status,
    ) {}

    /**
     * @throws TemplateError when the template is not an `.html` template, is missing or wrong, or the data does not fit it
     */
    public static function render(Templates $templates, string $name, object $data, ?string $locale = null, ?int $status = null): self
    {
        if (!str_ends_with($name, '.html')) {
            throw new TemplateError(sprintf('"%s" is not an HTML template; pages are rendered from .html templates.', $name));
        }

        return new self($templates->render($name, $data, $locale), $status);
    }

    public static function fromHtml(Html $html, ?int $status = null): self
    {
        return new self($html->markup, $status);
    }

    public function toResponse(ResponseContext $context): ResponseInterface
    {
        return $context
            ->responses
            ->createResponse($context->status($this->status))
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withBody($context->streams->createStream($this->html));
    }

    public static function describeResponse(): ResponseDescription
    {
        return new ResponseDescription(200, 'text/html', new ScalarType('string'));
    }
}
