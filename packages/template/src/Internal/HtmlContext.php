<?php

declare(strict_types=1);

namespace Shirakaba\Template\Internal;

/**
 * Where an HTML template stands after some of its static text: in element content, inside a
 * tag, in a quoted attribute value, in a comment or in the raw text of <script> or <style>
 * (design/12-mail-and-templates.md). It follows the tokenizer of the HTML standard closely
 * enough to place a printed value; it is not a validator.
 *
 * @internal
 */
final readonly class HtmlContext
{
    public const string TEXT = 'text';
    /** Just after "<". */
    public const string OPEN = 'open';
    public const string TAG_NAME = 'tag name';
    public const string END_TAG = 'end tag';
    public const string BEFORE_ATTRIBUTE = 'before attribute';
    public const string ATTRIBUTE_NAME = 'attribute name';
    public const string AFTER_ATTRIBUTE_NAME = 'after attribute name';
    public const string BEFORE_VALUE = 'before value';
    public const string DOUBLE_QUOTED = 'double-quoted value';
    public const string SINGLE_QUOTED = 'single-quoted value';
    public const string UNQUOTED = 'unquoted value';
    public const string COMMENT = 'comment';
    /** <!DOCTYPE ...>, <?...?> and other markup declarations. */
    public const string DECLARATION = 'declaration';
    /** The content of <script>, <style> and the other raw text elements. */
    public const string RAW_TEXT = 'raw text';
    /** The content of <title> and <textarea>: text in which only the end tag is markup. */
    public const string RCDATA = 'rcdata';

    /** @var list<string> */
    private const array RAW_TEXT_ELEMENTS = ['script', 'style', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript', 'plaintext'];
    /** @var list<string> */
    private const array RCDATA_ELEMENTS = ['title', 'textarea'];
    /** @var list<string> attributes whose value is a URL */
    private const array URL_ATTRIBUTES = [
        'href',
        'src',
        'action',
        'formaction',
        'poster',
        'cite',
        'background',
        'data',
        'codebase',
        'longdesc',
        'manifest',
        'ping',
        'icon',
        'lowsrc',
        'dynsrc',
        'xlink:href',
        'xml:base',
    ];

    private function __construct(
        public string $state,
        /** The open element: the tag being read, or the raw text or RCDATA element whose end is awaited. */
        public string $tag = '',
        /** The attribute whose name or value is being read, lower-cased. */
        public string $attribute = '',
        /** In a value: whether nothing has been written into it yet. */
        public bool $valueEmpty = true,
    ) {}

    public static function start(): self
    {
        return new self(self::TEXT);
    }

    /**
     * Whether a value printed after either context would be escaped the same way and the markup
     * after it read the same way. Between a tag's name and its attributes is one place, so
     * `<a{% if x %} class="y"{% endif %}>` is balanced.
     */
    public function equals(self $other): bool
    {
        return $this->key() === $other->key();
    }

    /**
     * @return array{string, string, string, bool}
     */
    private function key(): array
    {
        $inValue = in_array($this->state, [self::DOUBLE_QUOTED, self::SINGLE_QUOTED, self::UNQUOTED], true);

        return [
            in_array($this->state, [self::TAG_NAME, self::BEFORE_ATTRIBUTE, self::AFTER_ATTRIBUTE_NAME], true) ? 'in tag' : $this->state,
            $this->tag,
            $inValue || $this->state === self::ATTRIBUTE_NAME || $this->state === self::BEFORE_VALUE ? $this->attribute : '',
            $inValue && $this->valueEmpty,
        ];
    }

    /**
     * The context after a printed value, which only matters inside a value.
     */
    public function afterPrint(): self
    {
        return new self($this->state, $this->tag, $this->attribute, false);
    }

    /**
     * How a value printed here is written, or why one cannot be printed here.
     *
     * @return Escape|string the escape, or the reason as a sentence
     */
    public function escape(): Escape|string
    {
        return match ($this->state) {
            self::TEXT, self::RCDATA => Escape::Text,
            self::DOUBLE_QUOTED, self::SINGLE_QUOTED => $this->attributeEscape(),
            self::UNQUOTED, self::BEFORE_VALUE => sprintf('the value of the attribute "%s" must be quoted to print into it', $this->attribute),
            self::RAW_TEXT => sprintf(
                'values cannot be printed inside <%s>; pass data to scripts through a data- attribute and read it with dataset',
                $this->tag,
            ),
            self::COMMENT => 'values cannot be printed inside an HTML comment',
            self::DECLARATION => 'values cannot be printed inside a markup declaration',
            default => 'values can be printed in element content and in quoted attribute values, not inside a tag or its name',
        };
    }

    private function attributeEscape(): Escape|string
    {
        if (str_starts_with($this->attribute, 'on')) {
            return sprintf('values cannot be printed into the event handler "%s"; use a data- attribute and a script', $this->attribute);
        }
        if ($this->attribute === 'style') {
            return 'values cannot be printed into a style attribute; choose a class instead';
        }
        if ($this->attribute === 'srcset' || $this->attribute === 'imagesrcset') {
            return sprintf('values cannot be printed into "%s"; print each URL into its own src or href', $this->attribute);
        }
        if (in_array($this->attribute, self::URL_ATTRIBUTES, true)) {
            return $this->valueEmpty ? Escape::Url : Escape::UrlPart;
        }

        return Escape::Attribute;
    }

    /**
     * The context after the static text $text.
     */
    public function advance(string $text): self
    {
        $state = $this->state;
        $tag = $this->tag;
        $attribute = $this->attribute;
        $valueEmpty = $this->valueEmpty;
        $length = strlen($text);
        $i = 0;
        while ($i < $length) {
            $c = $text[$i];
            switch ($state) {
                case self::TEXT:
                    if ($c === '<') {
                        $state = self::OPEN;
                    }
                    $i++;
                    break;
                case self::OPEN:
                    if ($c === '!') {
                        $state = substr($text, $i + 1, 2) === '--' ? self::COMMENT : self::DECLARATION;
                        $i += $state === self::COMMENT ? 3 : 1;
                    } elseif ($c === '?') {
                        $state = self::DECLARATION;
                        $i++;
                    } elseif ($c === '/') {
                        $state = self::END_TAG;
                        $i++;
                    } elseif (self::isLetter($c)) {
                        $state = self::TAG_NAME;
                        $tag = strtolower($c);
                        $i++;
                    } else {
                        // A "<" that starts no tag is text.
                        $state = self::TEXT;
                    }
                    break;
                case self::TAG_NAME:
                    if ($c === '>') {
                        [$state, $tag] = self::afterStartTag($tag);
                    } elseif (self::isSpace($c) || $c === '/') {
                        $state = self::BEFORE_ATTRIBUTE;
                    } else {
                        $tag .= strtolower($c);
                    }
                    $i++;
                    break;
                case self::BEFORE_ATTRIBUTE:
                    if ($c === '>') {
                        [$state, $tag] = self::afterStartTag($tag);
                        $attribute = '';
                    } elseif (!self::isSpace($c) && $c !== '/') {
                        $state = self::ATTRIBUTE_NAME;
                        $attribute = strtolower($c);
                    }
                    $i++;
                    break;
                case self::ATTRIBUTE_NAME:
                    if ($c === '=') {
                        $state = self::BEFORE_VALUE;
                    } elseif ($c === '>') {
                        [$state, $tag] = self::afterStartTag($tag);
                        $attribute = '';
                    } elseif (self::isSpace($c)) {
                        $state = self::AFTER_ATTRIBUTE_NAME;
                    } elseif ($c === '/') {
                        $state = self::BEFORE_ATTRIBUTE;
                    } else {
                        $attribute .= strtolower($c);
                    }
                    $i++;
                    break;
                case self::AFTER_ATTRIBUTE_NAME:
                    if ($c === '=') {
                        $state = self::BEFORE_VALUE;
                    } elseif ($c === '>') {
                        [$state, $tag] = self::afterStartTag($tag);
                        $attribute = '';
                    } elseif ($c === '/') {
                        $state = self::BEFORE_ATTRIBUTE;
                    } elseif (!self::isSpace($c)) {
                        $state = self::ATTRIBUTE_NAME;
                        $attribute = strtolower($c);
                    }
                    $i++;
                    break;
                case self::BEFORE_VALUE:
                    $valueEmpty = true;
                    if ($c === '"') {
                        $state = self::DOUBLE_QUOTED;
                    } elseif ($c === "'") {
                        $state = self::SINGLE_QUOTED;
                    } elseif ($c === '>') {
                        [$state, $tag] = self::afterStartTag($tag);
                        $attribute = '';
                    } elseif (!self::isSpace($c)) {
                        $state = self::UNQUOTED;
                        $valueEmpty = false;
                    }
                    $i++;
                    break;
                case self::DOUBLE_QUOTED:
                case self::SINGLE_QUOTED:
                    if ($c === ($state === self::DOUBLE_QUOTED ? '"' : "'")) {
                        $state = self::BEFORE_ATTRIBUTE;
                        $attribute = '';
                    } else {
                        $valueEmpty = false;
                    }
                    $i++;
                    break;
                case self::UNQUOTED:
                    if ($c === '>') {
                        [$state, $tag] = self::afterStartTag($tag);
                        $attribute = '';
                    } elseif (self::isSpace($c)) {
                        $state = self::BEFORE_ATTRIBUTE;
                        $attribute = '';
                    }
                    $i++;
                    break;
                case self::COMMENT:
                    if (substr($text, $i, 3) === '-->') {
                        $state = self::TEXT;
                        $i += 3;
                    } else {
                        $i++;
                    }
                    break;
                case self::DECLARATION:
                case self::END_TAG:
                    if ($c === '>') {
                        $state = self::TEXT;
                        $tag = '';
                    }
                    $i++;
                    break;
                default:
                    // Raw text and RCDATA end only at their own end tag.
                    $end = stripos($text, '</' . $tag, $i);
                    if ($end === false) {
                        $i = $length;
                    } else {
                        $state = self::END_TAG;
                        $i = $end + 2 + strlen($tag);
                    }
            }
        }
        if ($state === self::TEXT) {
            $tag = '';
            $attribute = '';
            $valueEmpty = true;
        }

        return new self($state, $tag, $attribute, $valueEmpty);
    }

    /** ASCII whitespace as the HTML tokenizer reads it. */
    private static function isSpace(string $c): bool
    {
        return $c === ' ' || $c === "\t" || $c === "\n" || $c === "\r" || $c === "\f";
    }

    private static function isLetter(string $c): bool
    {
        return $c >= 'a' && $c <= 'z' || $c >= 'A' && $c <= 'Z';
    }

    /**
     * @return array{string, string} the state and open element after a start tag's ">"
     */
    private static function afterStartTag(string $tag): array
    {
        return match (true) {
            in_array($tag, self::RAW_TEXT_ELEMENTS, true) => [self::RAW_TEXT, $tag],
            in_array($tag, self::RCDATA_ELEMENTS, true) => [self::RCDATA, $tag],
            default => [self::TEXT, ''],
        };
    }
}
