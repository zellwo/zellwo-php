<?php
declare(strict_types=1);

use Zellwo\ApiException;
use Zellwo\Client;
use Zellwo\Generated\CompanyIn;
use Zellwo\Generated\ContactIn;
use Zellwo\Generated\ContactRef;
use Zellwo\Generated\IngestEvent;
use Zellwo\Generated\ArticleIn;
use Zellwo\Generated\MessageIn;
use Zellwo\Generated\ProductUpsertIn;
use Zellwo\Generated\RecordConversationIn;
use Zellwo\Generated\RecordedMessageIn;

require $argv[1] ?? dirname(__DIR__) . '/vendor/autoload.php';

$fixtures = dirname(__DIR__) . '/contract/cases';
$sequence = [
    'upsert_contact', 'log_event', 'log_event', 'upsert_company', 'upsert_product', 'send_message',
    'record_conversation', 'send_message.note', 'upsert_article', 'list_conversations',
    'delete_product.feed', 'send_message.invalid',
];
$mock = static function (string $method, string $url, array $headers, ?string $json) use ($fixtures, &$sequence): array {
    $fixture = array_shift($sequence);
    $case = json_decode(file_get_contents("$fixtures/$fixture.json"), false, 512, JSON_THROW_ON_ERROR);
    if ($case->request->method !== $method || $case->request->path !== parse_url($url, PHP_URL_PATH)) {
        throw new RuntimeException("Unexpected API call for $fixture");
    }
    $response = $case->responses[0];
    return [$response->status, isset($response->body) ? json_encode($response->body, JSON_THROW_ON_ERROR) : '', []];
};
$client = new Client('example', 'synthetic-token', transport: $mock);
$contact = new ContactRef(external_id: 'shop-42');

$saved = $client->contacts->upsert(new ContactIn(external_id: 'shop-42', email: 'alex+shop@example.com', email_verified: false));
$client->events->log(new IngestEvent('pageview', external_id: 'shop-42', extra: ['plan' => 'pro']));
// Report a purchase only after the backend confirms payment.
$client->events->log(new IngestEvent('purchase', external_id: 'shop-42', extra: ['order_id' => 'order-93', 'amount' => 49.95, 'currency' => 'EUR']));
$client->companies->upsert(new CompanyIn(name: 'Example Shop', external_id: 'company-42', tags: []));
$product = $client->products->upsert(new ProductUpsertIn(sku: 'sku-42', price: '12.30', title: 'Desk lamp'));

// This operation can send an external message when used with the real transport.
$sent = $client->messages->send(new MessageIn(contact: $contact, body: 'Your order is ready.', subject: 'Order update', idempotency_key: 'order-42-ready'));
printf("Queued %s\n", $sent->sent ? 'yes' : ($sent->reason ?? 'no'));

$recorded = $client->conversations->record(new RecordConversationIn(
    contact: $contact,
    external_reference: 'order:93',
    subject: 'Size',
    internal_note: 'Customer submitted a size check in My Orders.',
    message: new RecordedMessageIn(body: 'Size check'),
    idempotency_key: 'order:93:size',
));
$client->messages->send(new MessageIn(
    conversation_id: (string) $recorded->conversation->number,
    body: 'Warehouse confirmed the change.',
    internal: true,
));

$article = $client->articles->upsert(new ArticleIn(
    external_id: 'article-1',
    title: 'Shipping',
    content: 'Courier delivery',
    language: 'en',
    category: 'delivery',
    published: true,
));
printf("Article languages %s\n", implode(', ', $article->available_languages));
$page = $client->conversations->list(external_id: 'shop-42', limit: 10, offset: 0);
printf("Contact %s, product %s, %d conversations on this page.\n", $saved->id, $product->sku, count($page->items));

try {
    // Deletion is permanent when the API accepts it.
    $client->products->delete('feed-owned-sku');
} catch (ApiException $error) {
    if ($error->status !== 409) {
        throw $error;
    }
    printf("Product conflict (HTTP %d).\n", $error->status);
}
try {
    $client->messages->send(new MessageIn(contact: new ContactRef(email: 'oops'), body: 'Hello'));
} catch (ApiException $error) {
    if ($error->status !== 422) {
        throw $error;
    }
    printf("Invalid field %s.\n", $error->field ?? '(unspecified)');
}
if ($sequence !== []) {
    throw new RuntimeException('Some example requests did not run.');
}
