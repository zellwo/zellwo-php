<?php
declare(strict_types=1);
namespace Zellwo;

use Zellwo\Generated\ContactsResource;
use Zellwo\Generated\AudiencesResource;
use Zellwo\Generated\ArticlesResource;
use Zellwo\Generated\TasksResource;
use Zellwo\Generated\CampaignsResource;
use Zellwo\Generated\CompaniesResource;
use Zellwo\Generated\ProductsResource;
use Zellwo\Generated\MessagesResource;
use Zellwo\Generated\ConversationsResource;
use Zellwo\Generated\EventsResource;

final class Client
{
    private const API_PATH = '~\A/api/(?:[A-Za-z0-9._\~!$&\'()*+,;=:@/-]|%[0-9A-Fa-f]{2})*\z~';
    private const DOT_SEGMENT = '~(?:/|%2f|%5c)(?:\.|%2e){1,2}(?:/|%2f|%5c|\z)~i';
    public readonly ContactsResource $contacts;
    public readonly AudiencesResource $audiences;
    public readonly ArticlesResource $articles;
    public readonly TasksResource $tasks;
    public readonly CampaignsResource $campaigns;
    public readonly CompaniesResource $companies;
    public readonly ProductsResource $products;
    public readonly MessagesResource $messages;
    public readonly ConversationsResource $conversations;
    public readonly EventsResource $events;
    private readonly string $origin;
    private readonly \Closure $transport;
    private readonly \Closure $sleep;

    /**
     * @param null|callable(string, string, array, ?string, int): array{int, string, array<string, string>} $transport
     * @param null|callable(int): void $sleep
     */
    public function __construct(
        string $workspace,
        string $token,
        private readonly int $timeout = 10,
        private readonly int $retries = 2,
        ?callable $transport = null,
        ?callable $sleep = null,
    ) {
        if (!preg_match('/\A[\x21-\x7e]+\z/', $token) || !self::withinLimits($timeout, $retries)) {
            throw new ConfigurationException('Token, timeout, or retry configuration is invalid.');
        }
        $this->origin = self::resolveOrigin($workspace);
        $this->headers = [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
            'User-Agent' => 'zellwo-php/0.3.0',
        ];
        $this->transport = $transport === null ? CurlTransport::send(...) : $transport(...);
        $this->sleep = $sleep === null ? usleep(...) : $sleep(...);
        $this->contacts = new ContactsResource($this);
        $this->audiences = new AudiencesResource($this);
        $this->articles = new ArticlesResource($this);
        $this->tasks = new TasksResource($this);
        $this->campaigns = new CampaignsResource($this);
        $this->companies = new CompaniesResource($this);
        $this->products = new ProductsResource($this);
        $this->messages = new MessagesResource($this);
        $this->conversations = new ConversationsResource($this);
        $this->events = new EventsResource($this);
    }

    private readonly array $headers;

    private static function resolveOrigin(string $workspace): string
    {
        if (preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/i', $workspace)) {
            return 'https://' . strtolower($workspace) . '.zellwo.com';
        }
        $parts = parse_url($workspace);
        $host = $parts['host'] ?? '';
        if (($parts['scheme'] ?? '') !== 'https'
            || !(filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6))
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts ?: []))
            || !in_array($parts['path'] ?? '', ['', '/'], true)
            || str_contains($workspace, "\\")
        ) {
            throw new ConfigurationException('Workspace must be a slug or HTTPS origin.');
        }
        return 'https://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private static function withinLimits(int $timeout, int $retries): bool
    {
        return $timeout >= 1 && $retries >= 0 && $retries <= 2;
    }

    /**
     * Call any API path the token may use and return its decoded JSON, with objects as stdClass, or null for an empty answer.
     *
     * Paths and answers are not covered by SDK versioning. $timeout and $retries replace the client's for this call.
     *
     * @param array<string, scalar|null|list<scalar|null>> $query A list repeats its field.
     */
    public function request(string $method, string $path, array $query = [], mixed $body = null, ?int $timeout = null, ?int $retries = null): mixed
    {
        // Keep the token on the workspace host: no origin, query, fragment or dot segment, also percent-encoded.
        if (!preg_match(self::API_PATH, $path) || preg_match(self::DOT_SEGMENT, $path)) {
            throw new \InvalidArgumentException('Expected a percent-encoded path under /api/ without a query, fragment or dot segments.');
        }
        $timeout ??= $this->timeout;
        $retries ??= $this->retries;
        if (!preg_match('/\A(?:GET|POST|PUT|PATCH|DELETE)\z/', $method) || !self::withinLimits($timeout, $retries)) {
            throw new \InvalidArgumentException('Method, timeout, or retry count is invalid.');
        }
        [$status, $response] = $this->exchange($method, $path, self::encodeQuery($query), $body, $timeout, $retries);
        if ($status < 200 || $status >= 300) {
            throw self::refusal($status, $response);
        }
        if ($response === '') {
            return null;
        }
        try {
            return json_decode($response, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ResponseException('Successful response was not valid JSON.', $status);
        }
    }

    private static function encodeQuery(array $query): string
    {
        $pairs = [];
        foreach ($query as $name => $value) {
            foreach (is_array($value) ? $value : [$value] as $item) {
                if ($item !== null) {
                    $pairs[] = rawurlencode((string) $name) . '=' . rawurlencode(is_bool($item) ? ($item ? 'true' : 'false') : (string) $item);
                }
            }
        }
        return implode('&', $pairs);
    }

    /**
     * @internal
     * @template TResult of object
     * @param null|callable(\stdClass): TResult $hydrate
     * @return TResult|null
     */
    public function send(string $method, string $path, array $query, mixed $body, array $success, ?callable $hydrate = null): ?object
    {
        $parameters = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        [$status, $response] = $this->exchange($method, $path, $parameters, $body, $this->timeout, $this->retries);
        if (!in_array($status, $success, true)) {
            if ($status >= 200 && $status < 300) {
                throw new ResponseException('Unexpected successful status.', $status);
            }
            throw self::refusal($status, $response);
        }
        if ($status === 204) {
            return null;
        }
        try {
            return $hydrate(json_decode($response, false, 512, JSON_THROW_ON_ERROR));
        } catch (\JsonException | \TypeError | \UnexpectedValueException $error) {
            throw new ResponseException('Successful response did not match the expected JSON object.', $status);
        }
    }

    private static function refusal(int $status, string $response): ApiException
    {
        $error = json_decode($response);
        return new ApiException(
            is_string($error->detail ?? null) ? $error->detail : "Request failed with HTTP $status.",
            $status,
            is_string($error->field ?? null) ? $error->field : null,
        );
    }

    /** @return array{int, string} */
    private function exchange(string $method, string $path, string $parameters, mixed $body, int $timeout, int $retries): array
    {
        $url = $this->origin . $path . ($parameters === '' ? '' : '?' . $parameters);
        $json = $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $headers = $this->headers;
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        $budget = $method === 'GET' ? $retries : 0;
        for ($attempt = 0; ; $attempt++) {
            try {
                [$status, $body, $responseHeaders] = ($this->transport)($method, $url, $headers, $json, $timeout);
            } catch (TransportException $error) {
                if ($attempt >= $budget) {
                    throw $error;
                }
                $this->backoff($attempt, null, $timeout);
                continue;
            }
            if ($attempt >= $budget || !in_array($status, [429, 500, 502, 503, 504], true)) {
                return [$status, $body];
            }
            if (!$this->backoff($attempt, array_change_key_case($responseHeaders)['retry-after'] ?? null, $timeout)) {
                return [$status, $body];
            }
        }
    }

    private function backoff(int $attempt, ?string $retryAfter, int $timeout): bool
    {
        $delay = random_int(100_000, 200_000) * (2 ** $attempt);
        if ($retryAfter !== null) {
            $seconds = preg_match('/\A[0-9]+\z/', $retryAfter) ? (int) $retryAfter : max(0, strtotime($retryAfter) - time());
            if ($seconds >= $timeout) {
                return false;
            }
            $delay = max($delay, $seconds * 1_000_000);
        }
        ($this->sleep)($delay);
        return true;
    }

    public function __debugInfo(): array
    {
        return ['workspace' => $this->origin, 'timeout' => $this->timeout, 'retries' => $this->retries];
    }
}
