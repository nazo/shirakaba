# Mail and templates

Applications send mail: address confirmations, password resets, notifications. A mail needs a
subject, a plain-text body and usually an HTML body, often in the recipient's language, and must
leave only once the data it describes is committed. Mail has its own risks: header injection through
a subject or display name, HTML bodies built from user input, credentials sent without TLS, and slow
SMTP servers holding up a request. Non-ASCII subjects and names need RFC 2047 encoding, which
hand-written headers get wrong. The dependency policy rules out the usual mail and template
libraries, so Shirakaba has its own, kept small.

## Templates

`shirakaba/template` serves mail, plain-text exports and HTML pages. It is a package of its own, so
pages do not need the mailer.

- Templates are files under one directory, loaded by name, never by a path from user input; `..` and
  absolute names are refused.
- The data is a readonly object, not an array. Templates read its public properties and those of
  nested objects (`{{ user.name }}`): no method calls, no function calls, no arithmetic. A template
  cannot run code, so it cannot leak data or call services; the price is that every formatted value is
  prepared in PHP.
- The syntax is small and fixed:
  - `{{ path }}` prints a value;
  - `{% if path %}`, `{% elseif path %}`, `{% else %}`, `{% endif %}`, with `not`; conditions test
    booleans, empty strings, empty lists and null, nothing else;
  - `{% for item in path %}` ... `{% else %}` ... `{% endfor %}` over lists;
  - `{% layout "name" %}` wraps the template in a layout that prints `{{ content }}`;
  - `{% include "name" %}` renders another template of the same file type in place, with the same
    data object, and `{% include "name" with path %}` with the object at the path, such as each item
    of a loop. The included template sees no loop variables; includes nest at most 32 deep;
  - `{# comment #}`.

  A block tag or comment alone on its line removes the line, so text templates do not fill with blank
  lines. Filters, macros, blocks that a layout fills, and expressions are left out until an application
  needs them; a layout reads the page's data object for anything besides `{{ content }}`, such as the
  title.
- Printable values are `string`, `int`, `Stringable` and `Html`. Anything else is an error, so
  formatting (dates, amounts, plurals) happens in typed PHP code.
- Escaping follows the file type: `.txt` templates print as is and refuse `Html`; `.html` templates
  escape each value for where it stands in the markup (next section). An `Html` value (markup the
  application vouches for) is printed unescaped in element content. There is no `raw` filter.
- Templates are parsed into an immutable tree, kept per name in the application-scoped engine. Nothing
  is compiled to PHP or evaluated, so no writable directory is needed. Errors name the template, line
  and column.
- `TemplateChecker` (a test helper and the `templates:check` command) parses every template and, for
  templates declared with their data class, checks every path against that class's property types,
  including the item types of `list<T>`. Typos fail in CI instead of in a sent mail.
- Locales are a parameter, not global state: `render('welcome.txt', $data, 'ja-JP')` looks for
  `welcome.ja-JP.txt`, then `welcome.ja.txt`, then `welcome.txt`.

## HTML pages

Escaping every value with `htmlspecialchars` is not enough for pages: the same escaped string is
safe in element content and in a quoted attribute, but `javascript:` in an `href` runs when it is
clicked, and nothing escapes a value safely inside `<script>`, a `style` attribute, an event handler
or an unquoted attribute. HTML templates therefore escape by context, as Go's `html/template` does,
and decide the context when the template is parsed, not when it is rendered.

- **The markup is followed when the template is parsed.** The static text between tags is read with
  a small tokenizer that follows the HTML standard closely enough to tell element content, the inside
  of a tag, quoted and unquoted attribute values, comments, markup declarations, the raw text of
  `<script>`, `<style>` and the other raw text elements, and the text of `<title>` and `<textarea>`.
  Every `{{ }}` gets its escape from where it stands:

  | Where | Written as |
  |---|---|
  | element content, `<title>`, `<textarea>` | HTML-escaped; `Html` printed as it is |
  | a quoted attribute value | HTML-escaped, both quote characters included |
  | the start of a URL attribute (`href`, `src`, `action`, `formaction`, `poster`, `cite`, ...) | a scheme other than `http`, `https`, `mailto` and `tel` (after the leading spaces, control characters, tabs and line breaks a browser skips) becomes `about:invalid#unsafe-url`; then HTML-escaped |
  | later in a URL attribute (`href="/search?q={{ q }}"`) | percent-encoded with `rawurlencode`, then HTML-escaped |

- **Where no escape is safe, the template does not parse**: inside a tag or its name, an unquoted
  attribute value, an event handler attribute (`on*`), a `style` attribute, `srcset`, a comment, a
  declaration, and the content of `<script>`, `<style>` and the other raw text elements. Data for
  scripts goes into `data-` attributes and is read with `dataset`. `Html` is refused in attributes.
- **Branches leave the markup as they found it.** Each branch of an `{% if %}`, the body of a
  `{% for %}` and its `{% else %}` must end in the context they start in, so the context of every
  value is known without rendering; `<a{% if x %} class="y"{% endif %}>` is balanced, an `{% if %}`
  that opens a quote in one branch is not. An HTML template must end in element content, which makes
  layouts and includes safe to compose; `{% include %}` stands only in element content.
- **Pages are response values.** `Page::render($templates, 'users/show.html', $data)` renders an
  `.html` template into a `Page`, a `ResponseValue` sent as `text/html; charset=utf-8` with
  `X-Content-Type-Options: nosniff` and described as such to OpenAPI. A `Page` is built only from a
  template or from `Html`, so a handler cannot return unescaped markup by accident. This is why the
  package depends on `shirakaba/core`.
- **The checker covers pages too.** `TemplateChecker` follows includes with the class of the data they
  receive, reports a missing included template, and reports `Html` and `{{ content }}` printed into an
  attribute.

Not done: a JavaScript or CSS context (values inside scripts and styles stay refused), `srcset`
parsing, trusted URL values for schemes outside the list, and output that differs by the
`<meta http-equiv>` or other attributes around a value. Content-Security-Policy headers are the
application's choice, set in middleware.

## Mail

`shirakaba/mailer` needs ext-openssl for TLS and no third-party library.

- `Email` is an immutable value: `from`, `to`, `cc`, `bcc`, `replyTo`, `subject`, `text`, an optional
  `html`, attachments and extra headers. `Address` validates the address and refuses CR, LF and NUL in
  the address and the display name. Header names and values are checked the same way, so no header can
  be injected.
- `Mailer` has one method, `send(Email): SentEmail` (the Message-ID and the size).
- MIME is written by the package: `multipart/alternative` for text and HTML, `multipart/mixed` for
  attachments, `multipart/related` for inline images; quoted-printable bodies, RFC 2047 encoded words
  for non-ASCII headers, CRLF line endings and lines folded under 998 octets. `Date` comes from the
  PSR-20 clock and Message-ID from `random_bytes` and the sender's domain. Addresses with a non-ASCII
  local part are refused (SMTPUTF8 is not supported); non-ASCII domains are converted with IDNA when
  ext-intl is present.
- `SmtpTransport` speaks SMTP over `stream_socket_client`: implicit TLS (465) or STARTTLS (587),
  STARTTLS required by default, certificates verified, AUTH PLAIN and LOGIN only after TLS, timeouts
  on connecting and on every reply, a bound on reply length, and dot-stuffing.
  `SmtpTransport::fromDsn()` reads one `smtp://` or `smtps://` string for convenience.
- `TemplatedEmail` joins mail and templates: a mail template is `name.subject.txt`, `name.txt` and an
  optional `name.html`. The subject is rendered, trimmed and refused if it contains a line break.
- Every send can be reported as an `EmailSent` event (transport, recipient count, size, duration, error
  kind) without addresses, subject or content; `ObservedMailer($mailer, $scope)` does the reporting
  where a request or job scope exists.
- Testing: `RecordingMailer` keeps sent mail for assertions (the rendered text and HTML, links in the
  body); `NullMailer` and `LogMailer` (to a PSR-3 logger) do not send. The SMTP client is tested
  against a scripted connection, and against a local SMTP test server when `SHIRAKABA_TEST_SMTP_DSN` is
  set.

Providers' HTTP APIs, DKIM signing, bounce handling, Markdown bodies, HTML-to-text conversion, CSS
inlining and receiving mail are not part of the package.

## Sending outside the request

An SMTP exchange takes long and fails in ways a request should not wait for.

- `QueuedMailer` (`shirakaba/mailer-queue`, so the mailer itself needs no queue or database) is a
  `Mailer` built per request from the request's Writer. It pushes a `SendEmail` job in the caller's
  transaction, so the mail leaves only when the data is committed, with the queue's retries
  ([background work](10-background-work.md)). A permanent failure (SMTP 5xx) fails the job without
  retrying it. A retried job reuses its Message-ID so receivers can drop duplicates.
- Attachments travel in the job up to a size limit. For mail built from database rows, an application
  job (`SendWelcomeMail { userId }`) that renders when it runs is better, so the mail shows the data at
  sending time.
- A queued mail waits in the job's payload, and a failed job keeps it. Mail carrying a secret (a
  one-time code) is sent with `Writer::afterCommit()` instead, which is also faster for the waiting
  user.
