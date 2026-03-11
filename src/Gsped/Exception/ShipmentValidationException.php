<?php

declare(strict_types=1);

namespace Gsped\Exception;

class ShipmentValidationException extends GspedException
{
    /** @var array<string,mixed>|null */
    private $errorData;

    /**
     * @param array<string,mixed>|null $errorData
     */
    public function __construct(string $message, ?array $errorData = null)
    {
        parent::__construct($message);
        $this->errorData = $errorData;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getErrorData(): ?array
    {
        return $this->errorData;
    }
}
