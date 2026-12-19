# Zellwo Basic API for PHP

The Composer package is **zellwo/sdk**. It requires PHP 8.2 or newer and cURL. From your Composer project run

```sh
composer config repositories.zellwo vcs https://github.com/zellwo/zellwo-php
composer require zellwo/sdk:0.1.0
```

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

| Resource | Methods |
| --- | --- |
| contacts | upsert, get, delete, addToList, removeFromList |
| companies | upsert, get |
| products | upsert, get, delete |
| messages | send |
| conversations | record, list, get, reply, setStatus |
| events | log, logBatch |

Request constructors use wire field names. Omit optional arguments to leave those fields out. Explicit null clears nullable product fields where the API supports clearing. Use strings for exact decimal amounts and ISO strings for date fields. Map fields accept associative arrays or stdClass. Responses expose typed wire-name properties and preserve additional server fields when serialized to JSON. For paginated reads, use **limit** and **offset**, advance by the number of items received and stop on an empty page.

ApiException exposes **status**, **detail** and nullable **field**. A feed-owned product can return 409 and a validation error can return 422 with a field such as **contact.email**. Configuration, transport, timeout and malformed successful responses have distinct exception types. Reads retry transport errors and HTTP 429, 500, 502, 503 and 504 at most twice. Configure **timeout** in seconds per attempt and use **retries: 0** to disable read retries. A Retry-After that consumes the timeout budget ends the retry loop.

Writes make one attempt. Reuse the original payload and caller-supplied idempotency key if deliberately replaying a keyed message or conversation record. Those operations share a key space. A send can return **sent: false** with a **reason**, and a queued send can fail later. Contact deletion permanently removes associated conversations, messages and events. External replies can send messages and solving a conversation can trigger CRM rules.

The full source checkout includes examples and tests. The mocked example covers contact sync, pageviews, companies, products, keyed sends, internal notes, pagination and HTTP errors. Run these commands from the PHP package directory.

    composer dump-autoload
    php examples/integration.php
    php tests/contract.php

See the [Basic API reference](https://www.zellwo.com/docs/api/) for authentication and field definitions. This SDK is available under the [MIT license](LICENSE).
