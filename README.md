<p align="center">
  <a href="https://www.zellwo.com/">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset=".github/zellwo-dark.svg">
      <img src=".github/zellwo.svg" width="133" alt="Zellwo">
    </picture>
  </a>
</p>

<h1 align="center">PHP SDK</h1>

<p align="center">Manage contacts, conversations, articles and newsletters with the Zellwo Basic API.</p>
<p align="center">
  <a href="https://github.com/zellwo/zellwo-php/releases/tag/v0.3.0">v0.3.0</a> · PHP 8.2+ · <a href="LICENSE">MIT</a>
</p>
<p align="center">
  <a href="https://www.zellwo.com/docs/sdk/">SDK guide</a> ·
  <a href="https://www.zellwo.com/docs/api/">API reference</a> ·
  <a href="examples/">Examples</a> ·
  <a href="https://github.com/zellwo/zellwo-php/releases">Changelog</a>
</p>

## What is Zellwo?

**TL;DR:** Zellwo runs support, sales and marketing for online shops in one place, on one customer profile.

- **Support:** an AI agent answers on chat, email and SMS from your catalogue, orders and help articles, and hands over to your team when it should.
- **Marketing:** segments, campaigns and newsletters to the right contacts, with ad audiences kept in sync.
- **CRM and analytics:** every conversation, order and visit lands on one contact, with traffic, conversions and revenue on top.
- **Connected:** shop apps, this SDK for your own backend, and MCP for assistants such as Claude and ChatGPT.

[See Zellwo](https://www.zellwo.com/)

## Installation

SDK 0.3.0 supports Zellwo Basic API 1.3.0 with 40 methods across 10 resources. Use a single request to save a signup, record a support form with a private note, publish an article or schedule a newsletter.

The typed methods call the Basic API. Each method sends one workspace request. Zellwo applies the same permissions, consent and delivery rules as the workspace UI. For a call without a typed method see [Any other API path](#any-other-api-path).

The Composer package is [**zellwo/sdk**](https://packagist.org/packages/zellwo/sdk) on Packagist. It requires PHP 8.2 or newer and cURL. From your Composer project run

```sh
composer require zellwo/sdk
```

## Quickstart

After loading Composer’s autoloader, create a client and sync a contact.

    use Zellwo\Client;
    use Zellwo\Generated\ContactIn;
    use Zellwo\Generated\IngestEvent;

    $client = new Client('acme', getenv('ZELLWO_TOKEN'));
    $contact = $client->contacts->upsert(new ContactIn(
        external_id: 'account-42',
        email: 'alex@example.com',
        email_verified: false,
    ));
    $client->events->log(new IngestEvent(
        'pageview',
        external_id: 'account-42',
        timestamp: (int) (microtime(true) * 1000),
        extra: ['plan' => 'pro'],
    ));

Use a workspace slug or an HTTPS origin. Store the integration token on the server and create a new client after token rotation. Pass **email_verified: false** and **phone_verified: false** for unproven identifiers. Event ingestion requires active widget keys and returns after enqueueing. Batch calls accept 1–100 events as one request.

## Features

| Resource | Methods |
| --- | --- |
| `contacts` | `get`, `search`, `upsert`, `delete`, `addToList`, `removeFromList` |
| `companies` | `get`, `search`, `upsert`, `delete` |
| `conversations` | `list`, `get`, `record`, `update`, `reply`, `setStatus` |
| `messages` | `send` |
| `products` | `get`, `search`, `upsert`, `delete` |
| `events` | `list`, `log`, `logBatch` |
| `tasks` | `get`, `list`, `upsert`, `delete` |
| `articles` | `get`, `search`, `upsert`, `delete` |
| `campaigns` | `get`, `list`, `upsert`, `send` |
| `audiences` | `get`, `list`, `upsert`, `delete` |

Default integration tokens lack Tasks, Marketing and Knowledge access. Use a token with the required area grants for those resources and for named list updates on a contact. Use `campaigns->upsert()` to save a draft or pause a newsletter. Call `campaigns->send()` with its name and optional `send_at` to send now or later. Check campaign status by name after a timeout. Never retry a launch automatically.

### Record a support form

Save private context and the customer's message in one request. The private note stays with staff. The customer message can trigger automatic replies.

```php
use Zellwo\Generated\ContactRef;
use Zellwo\Generated\RecordConversationIn;
use Zellwo\Generated\RecordedMessageIn;

$recorded = $client->conversations->record(new RecordConversationIn(
    contact: new ContactRef(external_id: 'shop-42'),
    external_reference: 'order:93',
    subject: 'Size',
    internal_note: 'Customer selected size M in My Orders.',
    message: new RecordedMessageIn(body: 'Please change my order to size M.'),
    idempotency_key: 'order:93:size',
));
```

For a later note or reply, pass the conversation number as a string such as `'3363'` or use the UUID.

```php
use Zellwo\Generated\MessageIn;

$client->messages->send(new MessageIn(
    body: 'Address checked with the warehouse.',
    conversation_id: '3363',
    internal: true,
));
```

### Save an article

Save one language at a time. To add a translation, send the same external ID with a different language and the translated title and content. Publishing makes all saved languages public.

```php
use Zellwo\Generated\ArticleIn;

$article = $client->articles->upsert(new ArticleIn(
    external_id: 'article-1',
    title: 'Shipping',
    content: 'Courier delivery',
    language: 'en',
    published: false,
));
```

### Results and errors

Request constructors use wire field names. Omit optional arguments to leave those fields out. Explicit null clears nullable product fields where the API supports clearing. Use strings for exact decimal amounts and ISO strings for date fields. Map fields accept associative arrays or stdClass. Responses expose typed wire-name properties and preserve additional server fields when serialized to JSON. For paginated reads, use **limit** and **offset**, advance by the number of items received and stop on an empty page.

ApiException exposes **status**, **detail** and nullable **field**. A feed-owned product can return 409 and a validation error can return 422 with a field such as **contact.email**. Configuration, transport, timeout and malformed successful responses have distinct exception types. Reads retry transport errors and HTTP 429, 500, 502, 503 and 504 at most twice. Configure **timeout** in seconds per attempt and use **retries: 0** to disable read retries. A Retry-After that consumes the timeout budget ends the retry loop.

Writes make one attempt. Reuse the original payload and caller-supplied idempotency key if deliberately replaying a keyed message or conversation record. Those operations share a key space. A send can return **sent: false** with a **reason**, and a queued send can fail later. Contact deletion permanently removes associated conversations, messages and events. External replies can send messages and solving a conversation can trigger CRM rules.

The full source checkout includes examples and tests. The mocked example covers contact sync, pageviews, companies, products, keyed sends, form submissions, private notes, article saves, pagination and HTTP errors. Run these commands from the PHP package directory.

    composer dump-autoload
    php examples/integration.php
    php tests/contract.php

## Any other API path

`$client->request` calls any API path the token may use, over the same connection, token and error types as the typed methods.

```php
$page = $client->request('GET', '/api/v1/contacts', ['q' => 'alex', 'limit' => 20], timeout: 30);
```

Paths and answers called this way are not covered by SDK versioning. See the [API reference](https://www.zellwo.com/docs/api/). The path starts with `/api/` and carries no host, query, fragment or `..` segment. Percent-encode its values. The answer is the decoded JSON of any type, with objects as `stdClass`, or null when it is empty. `timeout` in seconds and `retries` replace the client's for this call. Only GET is ever retried.

See the [Basic API reference](https://www.zellwo.com/docs/api/) for authentication and field definitions. This SDK is available under the [MIT license](LICENSE).

---

<p align="center"><strong>Zellwo SDKs on GitHub</strong></p>
<p align="center">
  <a href="https://github.com/zellwo/zellwo-python"><img alt="" src=".github/sdk/python.svg" width="20" height="20" align="absmiddle">&nbsp;Python</a>
  <a href="https://github.com/zellwo/zellwo-node"><img alt="" src=".github/sdk/typescript.svg" width="20" height="20" align="absmiddle">&nbsp;TypeScript</a>
  <a href="https://github.com/zellwo/zellwo-php"><img alt="" src=".github/sdk/php.svg" width="20" height="20" align="absmiddle">&nbsp;PHP</a>
  <a href="https://github.com/zellwo/zellwo-go"><img alt="" src=".github/sdk/go.svg" width="20" height="20" align="absmiddle">&nbsp;Go</a>
  <a href="https://github.com/zellwo/zellwo-dotnet"><img alt="" src=".github/sdk/csharp.svg" width="20" height="20" align="absmiddle">&nbsp;C#</a>
</p>
