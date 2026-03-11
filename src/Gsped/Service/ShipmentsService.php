<?php

declare(strict_types=1);

namespace Gsped\Service;

use Gsped\Exception\CarrierRejectionException;
use Gsped\Exception\HttpException;
use Gsped\Exception\ShipmentValidationException;

final class ShipmentsService extends AbstractService
{
    /**
     * Creates a shipment with explicit Gsped status handling.
     *
     * HTTP 400: payload did not pass preliminary validation.
     * HTTP 200 + status 0.6: carrier rejected shipment data.
     * HTTP 200 + status 0: shipment accepted by carrier.
     *
     * @param array<string,mixed> $shipmentPayload
     * @return array<string,mixed>|null
     */
    public function createValidated(array $shipmentPayload): ?array
    {
        $response = $this->httpClient->request('POST', '/shipment', [], $shipmentPayload);
        $statusCode = $response->getStatusCode();
        $data = $response->getJson();

        if ($statusCode === 400) {
            $message = 'Shipment payload did not pass Gsped preliminary checks.';
            if (is_array($data) && isset($data['error']) && is_string($data['error'])) {
                $message .= ' ' . $data['error'];
            }

            throw new ShipmentValidationException($message, $data);
        }

        if ($statusCode !== 200) {
            throw new HttpException(
                'Gsped API returned HTTP ' . $statusCode . ' for endpoint /shipment',
                $response
            );
        }

        if (!is_array($data)) {
            throw new ShipmentValidationException('Gsped /shipment response is not a valid JSON object.');
        }

        $shipmentStatus = isset($data['status']) ? (float) $data['status'] : null;

        if ($shipmentStatus === 0.6) {
            $message = 'Carrier rejected shipment data.';
            if (isset($data['error']) && is_string($data['error'])) {
                $message .= ' ' . $data['error'];
            }

            throw new CarrierRejectionException($message, $data);
        }

        if ($shipmentStatus !== 0.0) {
            throw new ShipmentValidationException(
                'Unexpected Gsped shipment status value: ' . (string) $data['status'],
                $data
            );
        }

        if (!isset($data['id']) || $data['id'] === '') {
            throw new ShipmentValidationException('Shipment accepted but response does not include required id.', $data);
        }

        return $data;
    }

    /**
     * Backward-compatible alias.
     *
     * @param array<string,mixed> $shipmentPayload
     * @return array<string,mixed>|null
     */
    public function create(array $shipmentPayload): ?array
    {
        return $this->createValidated($shipmentPayload);
    }

    /**
     * Confirms a set of previously created shipment IDs.
     *
     * @param array<int,string> $ids
     * @return array<string,mixed>|null
     */
    public function confirm(array $ids): ?array
    {
        if ($ids === []) {
            throw new ShipmentValidationException('At least one shipment id is required for shipmentConfirm.');
        }

        $payload = ['id' => array_values($ids)];

        return $this->call('POST', '/shipmentConfirm', [], $payload);
    }

    /**
     * Gets shipment details by external or internal identifier.
     *
     * @return array<string,mixed>|null
     */
    public function getById(string $shipmentId): ?array
    {
        return $this->call('GET', '/shipment/' . rawurlencode($shipmentId));
    }

    /**
     * Requests shipment label generation (or returns existing label info).
     *
     * @return array<string,mixed>|null
     */
    public function getLabel(string $shipmentId): ?array
    {
        return $this->call('GET', '/shipmentLabel/' . rawurlencode($shipmentId));
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>|null
     */
    public function list(array $filters = []): ?array
    {
        return $this->call('GET', '/shipmentList', $filters);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function cancel(string $shipmentId): ?array
    {
        return $this->call('POST', '/shipmentDelete', [], ['id' => [$shipmentId]]);
    }

    /**
     * Patches (partially updates) an existing shipment.
     * Only send fields you want to change; omitted fields remain unchanged.
     *
     * @param array<string,mixed> $patchData
     * @return array<string,mixed>|null
     */
    public function patch(string $shipmentId, array $patchData): ?array
    {
        return $this->call('PATCH', '/shipment/' . rawurlencode($shipmentId), [], $patchData);
    }

    /**
     * Retrieves one or more shipments by the sender numeric reference (ddt_num).
     * GET /ShipmentByDdtnum
     *
     * @param array<string,mixed> $filters  e.g. ['ddt_num' => '12345']
     * @return array<string,mixed>|null
     */
    public function getByDdtNum(array $filters = []): ?array
    {
        return $this->call('GET', '/ShipmentByDdtnum', $filters);
    }

    /**
     * Retrieves one or more shipments by the sender alpha reference (ddt_alpha).
     * GET /ShipmentByDdtalpha
     *
     * @param array<string,mixed> $filters  e.g. ['ddt_alpha' => 'REF123']
     * @return array<string,mixed>|null
     */
    public function getByDdtAlpha(array $filters = []): ?array
    {
        return $this->call('GET', '/ShipmentByDdtalpha', $filters);
    }

    /**
     * Confirms all shipments sharing the same ddt_num.
     * POST /ShipmentConfirmByDdtnum
     *
     * @param array<string,mixed> $payload  e.g. ['ddt_num' => '12345']
     * @return array<string,mixed>|null
     */
    public function confirmByDdtNum(array $payload): ?array
    {
        return $this->call('POST', '/ShipmentConfirmByDdtnum', [], $payload);
    }

    /**
     * Returns external tracking references for a shipment.
     * GET /ShipmentReferences
     *
     * @param array<string,mixed> $filters  e.g. ['id' => '12345']
     * @return array<string,mixed>|null
     */
    public function getReferences(array $filters = []): ?array
    {
        return $this->call('GET', '/ShipmentReferences', $filters);
    }

    /**
     * Lists or creates pickup requests.
     *
     * List:   GET  /pickup   ($method = 'GET',  $payload = null)
     * Create: POST /pickup   ($method = 'POST', $payload = array)
     *
     * @param array<string,mixed> $queryOrPayload
     * @return array<string,mixed>|null
     */
    public function pickup(string $method = 'GET', array $queryOrPayload = []): ?array
    {
        if ($method === 'GET') {
            return $this->call('GET', '/pickup', $queryOrPayload);
        }

        return $this->call('POST', '/pickup', [], $queryOrPayload);
    }

    /**
     * Returns Proof-of-Delivery for a given shipment.
     * GET /POD/{id}
     *
     * @return array<string,mixed>|null
     */
    public function getPod(string $shipmentId): ?array
    {
        return $this->call('GET', '/POD/' . rawurlencode($shipmentId));
    }

    /**
     * Returns tracking events for a shipment.
     * GET /tracking
     *
     * @param array<string,mixed> $filters  e.g. ['id' => '12345']
     * @return array<string,mixed>|null
     */
    public function tracking(array $filters = []): ?array
    {
        return $this->call('GET', '/tracking', $filters);
    }

    /**
     * Requests label reprint for a shipment by Gsped ID.
     * POST /reprint/{id}
     *
     * @return array<string,mixed>|null
     */
    public function reprint(string $shipmentId): ?array
    {
        return $this->call('POST', '/reprint/' . rawurlencode($shipmentId));
    }

    /**
     * Requests label reprint using an external reference.
     * POST /reprintByReference
     *
     * @param array<string,mixed> $payload  e.g. ['reference' => 'REF123']
     * @return array<string,mixed>|null
     */
    public function reprintByReference(array $payload): ?array
    {
        return $this->call('POST', '/reprintByReference', [], $payload);
    }

    /**
     * Refreshes (renews) expired QR-code URLs for a shipment.
     * POST /shipment/refreshQr/{id}
     *
     * @return array<string,mixed>|null
     */
    public function refreshQr(string $shipmentId): ?array
    {
        return $this->call('POST', '/shipment/refreshQr/' . rawurlencode($shipmentId));
    }

    /**
     * Adds a single parcel to an existing shipment (Add Parcel feature).
     * POST /Parcels
     *
     * Accepted payload variants:
     *   1) ['id_sped' => '...', 'collo' => [...]]
     *   2) ['collo' => [...], <recipient fields>]
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>|null
     */
    public function addParcel(array $payload): ?array
    {
        return $this->call('POST', '/Parcels', [], $payload);
    }

    /**
     * Removes a parcel from an existing shipment (Add Parcel feature).
     * DELETE /Parcels
     *
     * @param string $shipmentId  Gsped shipment ID
     * @return array<string,mixed>|null
     */
    public function removeParcel(string $shipmentId): ?array
    {
        return $this->call('DELETE', '/Parcels', [], ['id_sped' => $shipmentId]);
    }

    /**
     * Closes a DDT group before confirm (CloseDoc).
     * Must be called BEFORE shipmentConfirm.
     * POST /closeDoc
     *
     * @param array<string,mixed> $payload  Must include ddt_num; optionally ddt_alpha, contrassegno, etc.
     * @return array<string,mixed>|null
     */
    public function closeDoc(array $payload): ?array
    {
        return $this->call('POST', '/closeDoc', [], $payload);
    }

    /**
     * Creates a Gsped shipment from an external courier tracking already present on another system.
     * POST /ShipmentFromCourier
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>|null
     */
    public function createFromCourier(array $payload): ?array
    {
        return $this->call('POST', '/ShipmentFromCourier', [], $payload);
    }
}
