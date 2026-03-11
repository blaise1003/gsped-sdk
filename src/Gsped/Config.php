<?php

declare(strict_types=1);

namespace Gsped;

final class Config
{
    /** @var string */
    private $baseUrl;

    /** @var string */
    private $apiKey;

    /** @var string|null */
    private $apiSecret;

    /** @var int */
    private $timeout;

    /** @var array<string,string> */
    private $defaultHeaders;

    /**
     * @param array<string,string> $defaultHeaders
     */
    public function __construct(
        string $baseUrl,
        string $apiKey,
        ?string $apiSecret = null,
        int $timeout = 30,
        array $defaultHeaders = []
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
        $this->apiSecret = $apiSecret;
        $this->timeout = $timeout;
        $this->defaultHeaders = $defaultHeaders;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    public function getApiSecret(): ?string
    {
        return $this->apiSecret;
    }

    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * @return array<string,string>
     */
    public function getDefaultHeaders(): array
    {
        return $this->defaultHeaders;
    }
}
