<?php

declare(strict_types=1);

namespace Gsped\Http;

final class HttpResponse
{
    /** @var int */
    private $statusCode;

    /** @var string */
    private $rawBody;

    /** @var array<string,mixed>|null */
    private $json;

    /**
     * @param array<string,mixed>|null $json
     */
    public function __construct(int $statusCode, string $rawBody, ?array $json = null)
    {
        $this->statusCode = $statusCode;
        $this->rawBody = $rawBody;
        $this->json = $json;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getRawBody(): string
    {
        return $this->rawBody;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getJson(): ?array
    {
        return $this->json;
    }

    public function isSuccessful(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }
}
