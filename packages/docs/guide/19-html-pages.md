# HTML pages

```sh
composer require shirakaba/template
```

Pages are `.html` templates rendered with a readonly data object and returned as a `Page`. The
templates are the ones mail uses ([sending mail](18-sending-mail.md)); in HTML, each value is
escaped for where it stands in the markup ([mail and templates](../design/12-mail-and-templates.md)).

## A page

```html
{# templates/users/show.html #}
{% layout "layout" %}
<h1>{{ user.name }}</h1>
<p><a href="{{ user.website }}">Website</a> · <a href="/users?page={{ page }}">Back</a></p>
{% if user.bio %}<div class="bio">{{ user.bio }}</div>{% endif %}
<ul>
{% for friend in friends %}
  {% include "users/card" with friend %}
{% else %}
  <li>No friends yet.</li>
{% endfor %}
</ul>
```

```html
{# templates/layout.html #}
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>{{ title }}</title></head>
<body>{{ content }}</body>
</html>
```

```html
{# templates/users/card.html: rendered with each friend #}
<li><a href="/users/{{ id }}">{{ name }}</a></li>
```

The data is a readonly class with public properties; format dates and amounts in PHP before they
reach it:

```php
final readonly class UserPage
{
    /** @param list<UserView> $friends */
    public function __construct(
        public string $title,
        public UserView $user,
        public array $friends,
        public int $page,
    ) {}
}

final readonly class UserHandlers
{
    public function __construct(private Templates $templates) {}   // application-scoped

    public function show(#[Path] int $id, #[Db] UserQueries $users): Page
    {
        $user = $users->get($id);

        return Page::render($this->templates, 'users/show.html', new UserPage($user->name, $user, $users->friends($id), 1));
    }
}

$templates = new Templates(new TemplateDirectory(__DIR__ . '/templates'));
```

`Page` is sent as `text/html; charset=utf-8` with `X-Content-Type-Options: nosniff`. Pass a status
as the last argument (`Page::render(..., status: 404)`), and a locale as the fourth, as for mail
(`users/show.ja.html` before `users/show.html`). `Page::fromHtml(new Html($markup))` serves markup
the application built and vouches for.

## What is escaped how

| Where `{{ }}` stands | What happens |
|---|---|
| element content, `<title>`, `<textarea>` | `<`, `>`, `&`, `"` and `'` become entities; `Html` is printed as it is |
| a quoted attribute value (`title="{{ x }}"`) | the same |
| the start of `href`, `src`, `action` and the other URL attributes | `javascript:`, `data:` and every other scheme but `http`, `https`, `mailto` and `tel` become `about:invalid#unsafe-url` |
| later in a URL attribute (`href="/search?q={{ q }}"`) | percent-encoded, so `/` too: print one path segment or query value at a time |

Some places refuse values when the template is parsed, with the line and column:

- inside a tag (`<a {{ attributes }}>`) or an unquoted value (`<a href={{ url }}>`): quote the value;
- an event handler (`onclick="..."`), a `style` attribute, `srcset`: use a class, a `data-`
  attribute or one URL per attribute;
- `<script>` and `<style>`: put the data in a `data-` attribute and read it in the script:

  ```html
  <div id="chart" data-points="{{ pointsJson }}"></div>
  <script>const points = JSON.parse(document.getElementById('chart').dataset.points);</script>
  ```

- comments and `<!DOCTYPE ...>`.

The branches of an `{% if %}` and the body of a `{% for %}` must close what they open, and a
template must end outside every tag, quote and comment. Choosing an attribute is fine
(`<a{% if active %} class="active"{% endif %} href="...">`); opening a quote in one branch and
closing it after `{% endif %}` is not.

## Forms

Print the values a form needs as ordinary attribute values. With
`shirakaba/session`, `CsrfProtection` already rejects cross-site posts by `Sec-Fetch-Site` and
`Origin` ([authentication, sessions and CSRF](07-authentication-and-sessions.md)), and handlers read
the posted fields with `#[FormBody]` ([forms and uploads](05-forms-and-uploads.md)).

```html
<form method="post" action="/users/{{ id }}">
  <input name="name" value="{{ name }}">
  <button>Save</button>
</form>
```

## Checking templates

Declare each page with its data class, and run the check in CI. It parses every template, follows
includes with the class of the data they receive, and reports paths that do not exist, values that
cannot be printed (null, `bool`, `Html` in an attribute) and included templates that are missing:

```php
TemplateCommands::register($cli, static fn (): TemplateDirectory => $directory, [
    'users/show' => UserPage::class,
]);
// app templates:check
```

In tests, assert on the rendered page through the test client:

```php
$response = $client->get('/users/1');
self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
self::assertStringContainsString('<h1>Ann</h1>', (string) $response->getBody());
```

Set a Content-Security-Policy in middleware for defence in depth; the templates do not add one.
