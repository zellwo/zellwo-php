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
        if (!preg_match('/\A[\x21-\x7e]+\z/', $token) || $timeout < 1 || $retries < 0 || $retries > 2) {
            throw new ConfigurationException('Token, timeout, or retry configuration is invalid.');
        }
        $this->origin = self::resolveOrigin($workspace);
        $this->headers = [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
            'User-Agent' => 'zellwo-php/0.2.0',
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

    /**
     * @internal
     * @template TResult of object
     * @param null|callable(\stdClass): TResult $hydrate
     * @return TResult|null
     */
    public function request(string $method, string $path, array $query, mixed $body, array $success, ?callable $hydrate = null): ?object
    {
        $parameters = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $url = $this->origin . $path . ($parameters === '' ? '' : '?' . $parameters);
        $json = $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $headers = $this->headers;
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        [$status, $response] = $this->attempt($method, $url, $headers, $json);
        if (!in_array($status, $success, true)) {
            if ($status >= 200 && $status < 300) {
                throw new ResponseException('Unexpected successful status.', $status);
            }
            $error = json_decode($response);
            throw new ApiException(
                is_string($error->detail ?? null) ? $error->detail : "Request failed with HTTP $status.",
                $status,
                is_string($error->field ?? null) ? $error->field : null,
            );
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

    private function attempt(string $method, string $url, array $headers, ?string $json): array
    {
        $budget = $method === 'GET' ? $this->retries : 0;
        for ($attempt = 0; ; $attempt++) {
            try {
                [$status, $body, $responseHeaders] = ($this->transport)($method, $url, $headers, $json, $this->timeout);
            } catch (TransportException $error) {
                if ($attempt >= $budget) {
                    throw $error;
                }
                $this->backoff($attempt, null);
                continue;
            }
            if ($attempt >= $budget || !in_array($status, [429, 500, 502, 503, 504], true)) {
                return [$status, $body];
            }
            if (!$this->backoff($attempt, array_change_key_case($responseHeaders)['retry-after'] ?? null)) {
                return [$status, $body];
            }
        }
    }

    private function backoff(int $attempt, ?string $retryAfter): bool
    {
        $delay = random_int(100_000, 200_000) * (2 ** $attempt);
        if ($retryAfter !== null) {
            $seconds = preg_match('/\A[0-9]+\z/', $retryAfter) ? (int) $retryAfter : max(0, strtotime($retryAfter) - time());
            if ($seconds >= $this->timeout) {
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
