<?php

declare(strict_types=1);

namespace Gsped\Exception;

class CarrierRejectionException extends GspedException
{
    /** @var array<string,mixed>|null */
    private $responseData;

    /**
     * @param array<string,mixed>|null $responseData
     */
    public function __construct(string $message, ?array $responseData = null)
    {
        parent::__construct($message);
        $this->responseData = $responseData;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getResponseData(): ?array
    {
        return $this->responseData;
    }
}
