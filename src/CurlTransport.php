<?php
declare(strict_types=1);

namespace Zellwo;

/** @internal */
final class CurlTransport
{
    /** @return array{int, string, array<string, string>} */
    public static function send(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new TransportException('Could not initialize cURL.');
        }
        $responseHeaders = [];
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => array_map(static fn ($name, $value) => "$name: $value", array_keys($headers), $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $handle, string $line) use (&$responseHeaders): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $responseHeaders = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
            $options[CURLOPT_FRESH_CONNECT] = true;
        }
        curl_setopt_array($handle, $options);
        $response = curl_exec($handle);
        if (!is_string($response)) {
            $code = curl_errno($handle);
            if ($code === CURLE_OPERATION_TIMEDOUT) {
                throw new TimeoutException('Request timed out.', $code);
            }
            throw new TransportException('cURL request failed.', $code);
        }
        return [curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $response, $responseHeaders];
    }
}
