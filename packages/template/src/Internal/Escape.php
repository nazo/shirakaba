<?php

declare(strict_types=1);

namespace Shirakaba\Template\Internal;

/**
 * How a printed value is written, decided when an HTML template is parsed from where the value
 * stands in the markup (design/12-mail-and-templates.md).
 *
 * @internal
 */
enum Escape
{
    /** Text templates: the value as it is. */
    case Raw;
    /** Element content, and the content of <title> and <textarea>: HTML-escaped; Html allowed. */
    case Text;
    /** A quoted attribute value: HTML-escaped, quotes included. */
    case Attribute;
    /** The start of a URL attribute's value: a scheme other than http, https, mailto or tel is replaced, then HTML-escaped. */
    case Url;
    /** Later in a URL attribute's value: percent-encoded, then HTML-escaped. */
    case UrlPart;
}
