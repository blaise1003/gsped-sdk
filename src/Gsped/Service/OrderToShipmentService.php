<?php

declare(strict_types=1);

namespace Gsped\Service;

/**
 * Converts an already-saved Gsped order into a shipment in a single call.
 * Endpoint: POST /OrderToShipment
 *
 * Typical request payload:
 * {
 *   "client_id":   "CLIENT_ID",  // (string) Gsped client identifier
 *   "order_ref":   "ORD-001",    // (string) external order reference already pushed via POST /orders
 *   "packages":    1,            // (int)    number of parcels
 *   "weight":      1.5,          // (float)  total weight in kg
 *   "platform":    "custom"      // (string, optional) originating platform
 * }
 *
 * Typical response:
 * {
 *   "status":     1,
 *   "order_ref":  "ORD-001",
 *   "label_jpg":  ["<base64>"],
 *   "label_pdf":  ["<base64>"],
 *   "label_zpl":  ["<base64>"]
 * }
 */
final class OrderToShipmentService extends AbstractService
{
    /**
     * Creates a shipment from a previously stored Gsped order.
     *
     * @param array<string,mixed> $payload  At minimum: client_id, order_ref, packages, weight
     * @return array<string,mixed>|null
     */
    public function create(array $payload): ?array
    {
        return $this->call('POST', '/OrderToShipment', [], $payload);
    }
}
