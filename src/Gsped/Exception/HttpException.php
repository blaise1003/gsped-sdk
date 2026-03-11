<?php

declare(strict_types=1);

namespace Gsped\Exception;

use Gsped\Http\HttpResponse;

class HttpException extends GspedException
{
    /** @var HttpResponse */
    private $response;

    public function __construct(string $message, HttpResponse $response)
    {
        parent::__construct($message, $response->getStatusCode());

        $this->response = $response;
    }

    public function getResponse(): HttpResponse
    {
        return $this->response;
    }
}
