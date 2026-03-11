<?php

declare(strict_types=1);

namespace Gsped;

use Gsped\Exception\HttpException;
use Gsped\Http\HttpClient;
use Gsped\Http\HttpResponse;
use Gsped\Service\OrdersService;
use Gsped\Service\OrderToShipmentService;
use Gsped\Service\RatingService;
use Gsped\Service\ShipmentsService;
use Gsped\Service\TransactionalEmailService;
use Gsped\Service\ValidationService;

final class GspedApi
{
    /** @var HttpClient */
    private $httpClient;

    /** @var ShipmentsService */
    private $shipments;

    /** @var OrdersService */
    private $orders;

    /** @var OrderToShipmentService */
    private $orderToShipment;

    /** @var RatingService */
    private $rating;

    /** @var TransactionalEmailService */
    private $transactionalEmail;

    /** @var ValidationService */
    private $validation;

    public function __construct(Config $config)
    {
        $this->httpClient = new HttpClient($config);
        $this->shipments          = new ShipmentsService($this->httpClient);
        $this->orders             = new OrdersService($this->httpClient);
        $this->orderToShipment    = new OrderToShipmentService($this->httpClient);
        $this->rating             = new RatingService($this->httpClient);
        $this->transactionalEmail = new TransactionalEmailService($this->httpClient);
        $this->validation         = new ValidationService($this->httpClient);
    }

    public function shipments(): ShipmentsService
    {
        return $this->shipments;
    }

    public function orders(): OrdersService
    {
        return $this->orders;
    }

    public function orderToShipment(): OrderToShipmentService
    {
        return $this->orderToShipment;
    }

    public function rating(): RatingService
    {
        return $this->rating;
    }

    public function transactionalEmail(): TransactionalEmailService
    {
        return $this->transactionalEmail;
    }

    public function validation(): ValidationService
    {
        return $this->validation;
    }

    /**
     * Internal helper if you need low-level access for endpoints not yet mapped.
     *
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
        $response = $this->httpClient->request($method, $endpoint, $query, $body, $headers);

        if (!$response->isSuccessful()) {
            throw new HttpException(
                'Gsped API returned HTTP ' . $response->getStatusCode() . ' for endpoint ' . $endpoint,
                $response
            );
        }

        return $response;
    }
}
