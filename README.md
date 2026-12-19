<p align="center">
  <a href="https://www.zellwo.com/">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset=".github/zellwo-dark.svg">
      <img src=".github/zellwo.svg" width="133" alt="Zellwo">
    </picture>
  </a>
</p>

<h1 align="center">PHP SDK</h1>

<p align="center">Sync contacts, log events and manage conversations with the Zellwo Basic API.</p>
<p align="center">
  <a href="https://github.com/zellwo/zellwo-php/releases/tag/v0.1.0">v0.1.0</a> · PHP 8.2+ · <a href="LICENSE">MIT</a>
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

The Composer package is [**zellwo/sdk**](https://packagist.org/packages/zellwo/sdk) on Packagist. It requires PHP 8.2 or newer and cURL. From your Composer project run

```sh
composer require zellwo/sdk
```

## Quickstart

Replace `acme` with your workspace and set `ZELLWO_TOKEN` on the server. This example writes a contact and logs a pageview. Events require active widget keys and can trigger automations.

```php
<?php
use Zellwo\Client;
use Zellwo\Generated\ContactIn;
use Zellwo\Generated\IngestEvent;

require 'vendor/autoload.php';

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
```

## Features

All 18 Basic API operations are available in v0.1.0. Use the [JavaScript widget](https://www.zellwo.com/docs/js/) for browser chat and tracking.

| Basic API methods |
| --- |
| **Find, create, update or delete a contact.**<br>`contacts->get` `contacts->upsert` `contacts->delete` |
| **Add a contact to a list or remove them.**<br>`contacts->addToList` `contacts->removeFromList` |
| **Look up a company or sync its details.**<br>`companies->get` `companies->upsert` |
| **Read, sync or remove catalogue items.**<br>`products->get` `products->upsert` `products->delete` |
| **List conversations, read a thread or record a new conversation.**<br>`conversations->list` `conversations->get` `conversations->record` |
| **Reply to a thread or change its status.**<br>`conversations->reply` `conversations->setStatus` |
| **Send an email or SMS.**<br>`messages->send` |
| **Log one event or a batch of up to 100.**<br>`events->log` `events->logBatch` |

## Working with the client

Use a workspace slug or an HTTPS origin. Store the integration token on the server and create a new client after token rotation. Pass **email_verified: false** and **phone_verified: false** for unproven identifiers. Event ingestion requires active widget keys and returns after enqueueing. Batch calls accept 1–100 events as one request.

Request constructors use wire field names. Omit optional arguments to leave those fields out. Explicit null clears nullable product fields where the API supports clearing. Use strings for exact decimal amounts and ISO strings for date fields. Map fields accept associative arrays or stdClass. Responses expose typed wire-name properties and preserve additional server fields when serialized to JSON. For paginated reads, use **limit** and **offset**, advance by the number of items received and stop on an empty page.

ApiException exposes **status**, **detail** and nullable **field**. A feed-owned product can return 409 and a validation error can return 422 with a field such as **contact.email**. Configuration, transport, timeout and malformed successful responses have distinct exception types. Reads retry transport errors and HTTP 429, 500, 502, 503 and 504 at most twice. Configure **timeout** in seconds per attempt and use **retries: 0** to disable read retries. A Retry-After that consumes the timeout budget ends the retry loop.

Writes make one attempt. Reuse the original payload and caller-supplied idempotency key if deliberately replaying a keyed message or conversation record. Those operations share a key space. A send can return **sent: false** with a **reason**, and a queued send can fail later. Contact deletion permanently removes associated conversations, messages and events. External replies can send messages and solving a conversation can trigger CRM rules.

The full source checkout includes examples and tests. The mocked example covers contact sync, pageviews, companies, products, keyed sends, internal notes, pagination and HTTP errors. Run these commands from the PHP package directory.

    composer dump-autoload
    php examples/integration.php
    php tests/contract.php

## License

[MIT](LICENSE) © Zellwo.

---

<p align="center"><strong>Zellwo SDKs on GitHub</strong></p>
<p align="center">
  <a href="https://github.com/zellwo/zellwo-python"><img alt="" src=".github/sdk/python.svg" width="20" height="20" align="absmiddle">&nbsp;Python</a>
  <a href="https://github.com/zellwo/zellwo-node"><img alt="" src=".github/sdk/typescript.svg" width="20" height="20" align="absmiddle">&nbsp;TypeScript</a>
  <a href="https://github.com/zellwo/zellwo-php"><img alt="" src=".github/sdk/php.svg" width="20" height="20" align="absmiddle">&nbsp;PHP</a>
  <a href="https://github.com/zellwo/zellwo-go"><img alt="" src=".github/sdk/go.svg" width="20" height="20" align="absmiddle">&nbsp;Go</a>
  <a href="https://github.com/zellwo/zellwo-dotnet"><img alt="" src=".github/sdk/csharp.svg" width="20" height="20" align="absmiddle">&nbsp;C#</a>
</p>
