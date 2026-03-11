<?php

declare(strict_types=1);

namespace Gsped\Service;

use Gsped\Exception\HttpException;
use Gsped\Http\HttpClient;

abstract class AbstractService
{
    /** @var HttpClient */
    protected $httpClient;

    public function __construct(HttpClient $httpClient)
    {
        $this->httpClient = $httpClient;
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed>|null $body
     * @param array<string,string> $headers
     * @return array<string,mixed>|null
     */
    protected function call(
        string $method,
        string $endpoint,
        array $query = [],
        ?array $body = null,
        array $headers = []
    ): ?array {
        $response = $this->httpClient->request($method, $endpoint, $query, $body, $headers);

        if (!$response->isSuccessful()) {
            throw new HttpException(
                'Gsped API returned HTTP ' . $response->getStatusCode() . ' for endpoint ' . $endpoint,
                $response
            );
        }

        return $response->getJson();
    }
}
