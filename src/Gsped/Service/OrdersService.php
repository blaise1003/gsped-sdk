<?php

declare(strict_types=1);

namespace Gsped\Service;

final class OrdersService extends AbstractService
{
    /**
     * Sends or updates order data to Gsped.
     *
     * @param array<string,mixed> $orderPayload
     * @return array<string,mixed>|null
     */
    public function upsert(array $orderPayload): ?array
    {
        return $this->call('POST', '/orders', [], $orderPayload);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getById(string $orderId): ?array
    {
        return $this->call('GET', '/orders/' . rawurlencode($orderId));
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>|null
     */
    public function list(array $filters = []): ?array
    {
        return $this->call('GET', '/orders', $filters);
    }

    /**
     * Partially updates an existing order via PATCH.
     * Only send the fields you want to change.
     *
     * @param array<string,mixed> $patchData
     * @return array<string,mixed>|null
     */
    public function update(string $orderId, array $patchData): ?array
    {
        return $this->call('PATCH', '/orders/' . rawurlencode($orderId), [], $patchData);
    }
}
