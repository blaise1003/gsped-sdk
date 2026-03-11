<?php

declare(strict_types=1);

namespace Gsped\Http;

use Gsped\Config;
use Gsped\Exception\TransportException;

final class HttpClient
{
    /** @var Config */
    private $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed>|null $body
     * @param array<string,string> $headers
     */
    public function request(
        string $method,
        string $endpoint,
        array $query = [],
        ?array $body = null,
        array $headers = []
    ): HttpResponse {
        $url = $this->buildUrl($endpoint, $query);
        $curl = curl_init();

        if ($curl === false) {
            throw new TransportException('Unable to initialize cURL.');
        }

        $normalizedMethod = strtoupper($method);
        $requestHeaders = $this->buildHeaders($headers, $body !== null);

        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $normalizedMethod);
        curl_setopt($curl, CURLOPT_TIMEOUT, $this->config->getTimeout());
        curl_setopt($curl, CURLOPT_HTTPHEADER, $requestHeaders);

        if ($body !== null) {
            $encodedBody = json_encode($body);
            if ($encodedBody === false) {
                throw new TransportException('Unable to encode request body as JSON.');
            }
            curl_setopt($curl, CURLOPT_POSTFIELDS, $encodedBody);
        }

        $rawBody = curl_exec($curl);
        if ($rawBody === false) {
            $error = curl_error($curl);
            curl_close($curl);
            throw new TransportException('Transport error: ' . $error);
        }

        $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        $rawBodyString = (string) $rawBody;
        $decoded = json_decode($rawBodyString, true);
        if (!is_array($decoded)) {
            $decoded = null;
        }

        return new HttpResponse($statusCode, $rawBodyString, $decoded);
    }

    /**
     * @param array<string,mixed> $query
     */
    private function buildUrl(string $endpoint, array $query): string
    {
        $base = $this->config->getBaseUrl();
        $path = '/' . ltrim($endpoint, '/');
        $url = $base . $path;

        if ($query === []) {
            return $url;
        }

        return $url . '?' . http_build_query($query);
    }

    /**
     * @param array<string,string> $headers
     * @return string[]
     */
    private function buildHeaders(array $headers, bool $isJsonBody): array
    {
        $merged = $this->config->getDefaultHeaders();

        $merged['Accept'] = 'application/json';
        $merged['X-API-KEY'] = $this->config->getApiKey();

        $secret = $this->config->getApiSecret();
        if ($secret !== null && $secret !== '') {
            $merged['X-API-SECRET'] = $secret;
        }

        if ($isJsonBody) {
            $merged['Content-Type'] = 'application/json';
        }

        foreach ($headers as $key => $value) {
            $merged[$key] = $value;
        }

        $normalized = [];
        foreach ($merged as $name => $value) {
            $normalized[] = $name . ': ' . $value;
        }

        return $normalized;
    }
}
