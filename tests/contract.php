<?php
declare(strict_types=1);

use Zellwo\ApiException;
use Zellwo\Client;
use Zellwo\ConfigurationException;
use Zellwo\Generated\IngestEvent;
use Zellwo\Generated\ContactIn;
use Zellwo\Generated\CompanyIn;
use Zellwo\Generated\MessageIn;
use Zellwo\Generated\ContactRef;
use Zellwo\Generated\RecordConversationIn;
use Zellwo\Generated\RecordedMessageIn;
use Zellwo\ResponseException;
use Zellwo\TimeoutException;

require dirname(__DIR__) . '/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function sameWire(mixed $actual, mixed $expected): bool
{
    $actual = json_decode(json_encode($actual, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), false, 512, JSON_THROW_ON_ERROR);
    return canonical($actual) === canonical($expected);
}

function canonical(mixed $value): mixed
{
    if (is_object($value)) {
        $fields = get_object_vars($value);
        ksort($fields);
        return ['object', array_map(canonical(...), $fields)];
    }
    return is_array($value) ? ['list', array_map(canonical(...), $value)] : $value;
}

function model(mixed $value, array $schema, array $components): mixed
{
    if ($value === null) {
        return null;
    }
    if (isset($schema['$ref'])) {
        $name = basename($schema['$ref']);
        $class = 'Zellwo\\Generated\\' . $name;
        $definition = $components[$name];
        $named = [];
        $extra = [];
        foreach (get_object_vars($value) as $key => $field) {
            if (isset($definition['properties'][$key])) {
                $named[$key] = model($field, $definition['properties'][$key], $components);
            } else {
                $extra[$key] = $field;
            }
        }
        if ($extra !== []) {
            $named['extra'] = $extra;
        }
        return new $class(...$named);
    }
    if (($schema['type'] ?? null) === 'array') {
        return array_map(static fn ($item) => model($item, $schema['items'], $components), $value);
    }
    foreach ($schema['anyOf'] ?? $schema['oneOf'] ?? [] as $alternative) {
        if (isset($alternative['$ref'])) {
            return model($value, $alternative, $components);
        }
    }
    return $value;
}

function replay(object $case, array $operations, array $schemas, string $name): void
{
    $attempt = 0;
    $mock = static function (string $method, string $url, array $headers, ?string $json, int $timeout) use ($case, &$attempt, $name): array {
        $request = $case->request;
        [$originPath, $query] = array_pad(explode('?', $url, 2), 2, '');
        $expected = http_build_query((array) $request->query, '', '&', PHP_QUERY_RFC3986);
        $pairs = $query === '' ? [] : explode('&', $query);
        $expectedPairs = $expected === '' ? [] : explode('&', $expected);
        sort($pairs);
        sort($expectedPairs);
        check($originPath === 'https://acme.zellwo.com' . $request->path && $pairs === $expectedPairs, "$name URL");
        check($headers['Authorization'] === 'Bearer synthetic-token' && $timeout === 10, "$name credentials and timeout");
        check($method === $request->method, "$name method");
        check(($json !== null) === isset($headers['Content-Type']), "$name content type");
        check(sameWire($json === null ? null : json_decode($json, false, 512, JSON_THROW_ON_ERROR), $request->body ?? null), "$name request body");
        $response = $case->responses[$attempt++];
        return [$response->status, isset($response->body) ? json_encode($response->body, JSON_THROW_ON_ERROR) : '', (array) ($response->headers ?? [])];
    };
    [$resource, $method] = explode('.', $operations[$case->binding ?? $case->operationId]);
    $method = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $method))));
    $arguments = (array) $case->pathParams + (array) $case->request->query;
    foreach ($schemas['parameters'][$case->operationId] as $parameter) {
        $key = $parameter['name'];
        if (isset($arguments[$key]) && ($parameter['schema']['type'] ?? null) === 'integer') {
            $arguments[$key] = (int) $arguments[$key];
        }
    }
    if (isset($case->request->body)) {
        $arguments['body'] = model($case->request->body, $schemas['requests'][$case->operationId], $schemas['components']);
    }
    $client = new Client('acme', 'synthetic-token', transport: $mock, sleep: static fn () => null);
    $last = $case->responses[array_key_last($case->responses)];
    try {
        $result = $client->$resource->$method(...$arguments);
        check($last->status < 300 && sameWire($result, $last->body ?? null), "$name result");
    } catch (ApiException $error) {
        check($error->status === $last->status && $error->field === ($last->body->field ?? null), "$name error");
    }
    check($attempt === $case->expect->attempts, "$name attempts");
}

$contract = dirname(__DIR__) . '/contract';
$openapi = json_decode(file_get_contents("$contract/openapi.json"), true, 512, JSON_THROW_ON_ERROR);
$operations = json_decode(file_get_contents("$contract/operations.json"), true, 512, JSON_THROW_ON_ERROR);
$schemas = ['components' => $openapi['components']['schemas'], 'requests' => []];
foreach ($openapi['paths'] as $verbs) {
    foreach ($verbs as $operation) {
        $schemas['parameters'][$operation['operationId']] = $operation['parameters'] ?? [];
        if (isset($operation['requestBody'])) {
            $schemas['requests'][$operation['operationId']] = $operation['requestBody']['content']['application/json']['schema'];
        }
    }
}
$coverage = [];
$files = glob("$contract/cases/*.json");
foreach ($files as $file) {
    $case = json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
    replay($case, $operations, $schemas, basename($file));
    $coverage[$case->binding ?? $case->operationId] = true;
}
check(!array_diff_key($operations, $coverage), 'Every operation has a fixture.');

check(sameWire(new ContactIn(properties: null), (object) ['properties' => null]), 'Explicit null map');
check(sameWire(new CompanyIn(name: 'Example', external_id: 'test', tags: null), (object) ['name' => 'Example', 'external_id' => 'test', 'tags' => null]), 'Explicit null list');

$contact = new ContactRef(external_id: 'shop-42');
$signup = new ContactIn('acme', '', 'alex@example.com', false, 'shop-42', 'Alex', '', false, null, false, ['plan' => 'pro']);
check($signup->external_id === 'shop-42' && $signup->properties['plan'] === 'pro', 'ContactIn positional order');
$company = new CompanyIn('Acme', 'acme', '', '', '', '', '', '', ['retail'], '', 'acme.example');
check($company->tags === ['retail'] && $company->website === 'acme.example', 'CompanyIn positional order');
$message = new MessageIn($contact, 'Hello', [], 'email', 2, 'order-93', 'sent-93', 'new', 'Update');
check($message->department_id === 2 && $message->idempotency_key === 'sent-93' && $message->subject === 'Update', 'MessageIn positional order');
$record = new RecordConversationIn($contact, null, null, 'order-93', 'form-93', 'open', new RecordedMessageIn('Hello'), 'Open', 'Size');
check($record->external_reference === 'order-93' && $record->message->body === 'Hello' && $record->subject === 'Size', 'RecordConversationIn positional order');
$legacy = new Client('acme', 'token', transport: static function (string $method, string $url) use ($contract): array {
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    check($query === ['status' => 'Open', 'limit' => '20', 'offset' => '0'], 'Conversation list positional order');
    $page = json_decode(file_get_contents("$contract/cases/list_conversations.json"), false, 512, JSON_THROW_ON_ERROR)->responses[0]->body;
    unset($page->items[0]->assignee, $page->items[0]->priority);
    return [200, json_encode($page, JSON_THROW_ON_ERROR), []];
});
$thread = $legacy->conversations->list(null, null, null, 'Open', 20, 0)->items[0];
check($thread->priority === null && $thread->assignee === null, 'Legacy conversation optional fields');

$attempts = 0;
$delays = [];
$read = new Client('https://unit.example/', 'read-token', transport:
    static function (string $method, string $url, array $headers) use (&$attempts): array {
        check($url === 'https://unit.example/api/v1/products?sku=test', 'Workspace origin');
        check($headers['Authorization'] === 'Bearer read-token', 'Read client token');
        return match (++$attempts) {
            1 => throw new TimeoutException('Request timed out.'),
            2 => [429, '', ['Retry-After' => '1']],
            default => [503, 'untrusted proxy text', []],
        };
    }, sleep: static function (int $delay) use (&$delays): void {
        $delays[] = $delay;
    });
try {
    $read->products->get('test');
    throw new RuntimeException('Expected exhausted read error.');
} catch (ApiException $error) {
    check($attempts === 3 && count($delays) === 2 && $delays[1] === 1_000_000, 'Read retry budget and Retry-After');
    check($error->status === 503 && $error->detail === 'Request failed with HTTP 503.' && $error->field === null, 'Plain text error fallback');
}

$writes = 0;
$write = new Client('separate', 'write-token', transport: static function (string $method, string $url, array $headers) use (&$writes): array {
    $writes++;
    check($url === 'https://separate.zellwo.com/api/v1/messages', 'Write client origin');
    check($headers['Authorization'] === 'Bearer write-token', 'Write client token');
    throw new TimeoutException('Request timed out.');
});
try {
    $write->messages->send(new MessageIn(contact: new ContactRef(external_id: 'trial'), body: 'Hello', idempotency_key: 'trial-1'));
    throw new RuntimeException('Expected ambiguous send timeout.');
} catch (TimeoutException) {
    check($writes === 1, 'Writes cannot retry after timeout.');
}
try {
    $write->events->logBatch(array_fill(0, 101, new IngestEvent('pageview')));
    throw new RuntimeException('Expected batch rejection.');
} catch (InvalidArgumentException) {
    check($writes === 1, 'Invalid batch never reaches transport.');
}
$badResponse = new Client('acme', 'token', retries: 0, transport: static fn () => [200, '{"id":"bad"}', []]);
try {
    $badResponse->contacts->get(external_id: 'trial');
    throw new RuntimeException('Expected invalid successful response.');
} catch (ResponseException $error) {
    check($error->getCode() === 200, 'Malformed response status');
}
$calls = [];
$reply = [204, '', []];
$raw = new Client('acme', 'token', transport: static function (string $method, string $url, array $headers, ?string $json, int $timeout) use (&$calls, &$reply): array {
    $calls[] = [$method, $url, $headers['Authorization'], $json, $timeout];
    return $reply;
}, sleep: static fn () => null);
foreach ([[200, '{"id":1}', (object) ['id' => 1]], [202, '[{"id":1}]', [(object) ['id' => 1]]], [204, '', null], [200, '', null]] as [$status, $text, $expected]) {
    $reply = [$status, $text, []];
    $result = $raw->request('GET', '/api/v1/contacts', ['q' => 'a+b', 'tag' => ['x', 'y'], 'open' => true, 'skip' => null], timeout: 45);
    check($result == $expected && gettype($result) === gettype($expected), "Request answer $status");
    check(array_pop($calls) === ['GET', 'https://acme.zellwo.com/api/v1/contacts?q=a%2Bb&tag=x&tag=y&open=true', 'Bearer token', null, 45], 'Request URL, token and timeout');
}
foreach ([['POST', null, 1], ['GET', null, 3], ['GET', 0, 1]] as [$method, $budget, $attempts]) {
    $calls = [];
    $reply = [503, '{"detail":"Refused","field":"email"}', []];
    try {
        $raw->request($method, '/api/v1/contacts', body: ['id' => 1], retries: $budget);
        throw new RuntimeException('Expected a refusal.');
    } catch (ApiException $error) {
        check([$error->status, $error->detail, $error->field] === [503, 'Refused', 'email'], 'Request refusal');
        check(count($calls) === $attempts && $calls[0][3] === '{"id":1}', "Request $method attempts");
    }
}
$calls = [];
foreach (["https://other.example.com/api/x", "//other.example.com/api/x", "/other", "/api", "/api/../admin", "/api/v1/..", "/api/%2e%2E/admin", "/api/v1/.%2e%2fadmin", "/api/x%5c..%5cadmin", "/api/x\\..\\admin", "/api/x?a=1", "/api/x#a", "/api/x y", "/api/x%2", "/api/x\n"] as $path) {
    try {
        $raw->request('GET', $path);
        throw new RuntimeException("Expected a refusal of $path");
    } catch (InvalidArgumentException) {
        check($calls === [], 'A refused path is never sent');
    }
}
try {
    $raw->request('HEAD', '/api/v1/contacts');
    throw new RuntimeException('Expected a refusal of HEAD');
} catch (InvalidArgumentException) {
    check($calls === [], 'A refused method is never sent');
}
foreach (['http://unit.example', 'https://user@unit.example', 'https://unit.example/path', 'https://unit.example/?', 'https://unit.example/#'] as $origin) {
    try {
        new Client($origin, 'token');
        throw new RuntimeException('Expected invalid origin rejection.');
    } catch (ConfigurationException) {
    }
}
printf("PHP %s: %d shared cases across %d operations plus transport and configuration checks.\n", PHP_VERSION, count($files), count($coverage));
