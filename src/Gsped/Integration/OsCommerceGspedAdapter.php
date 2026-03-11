<?php

declare(strict_types=1);

namespace Gsped\Integration;

use Gsped\GspedApi;

final class OsCommerceGspedAdapter
{
    /** @var GspedApi */
    private $api;

    public function __construct(GspedApi $api)
    {
        $this->api = $api;
    }

    /**
     * Builds a Gsped order payload from an osCommerce-like order array.
     *
     * @param array<string,mixed> $order
     * @return array<string,mixed>
     */
    public function mapOrderToGspedPayload(array $order): array
    {
        $customerName = $this->splitFullName((string) ($order['customers_name'] ?? $order['delivery_name'] ?? ''));
        $deliveryName = $this->splitFullName((string) ($order['delivery_name'] ?? ''));
        $totals = $this->extractTotals($order);

        return [
            'external_order_id' => (string) ($order['orders_id'] ?? ''),
            'created_at' => $this->normalizeDate((string) ($order['date_purchased'] ?? '')),
            'customer' => [
                'firstname' => (string) ($order['customers_firstname'] ?? $customerName['firstname']),
                'lastname' => (string) ($order['customers_lastname'] ?? $customerName['lastname']),
                'company' => (string) ($order['delivery_company'] ?? ''),
                'email' => (string) ($order['customers_email_address'] ?? ''),
                'phone' => (string) ($order['customers_telephone'] ?? ''),
            ],
            'shipping_address' => [
                'firstname' => (string) ($order['delivery_firstname'] ?? $deliveryName['firstname']),
                'lastname' => (string) ($order['delivery_lastname'] ?? $deliveryName['lastname']),
                'street' => (string) ($order['delivery_street_address'] ?? ''),
                'street2' => (string) ($order['delivery_suburb'] ?? ''),
                'postcode' => (string) ($order['delivery_postcode'] ?? ''),
                'city' => (string) ($order['delivery_city'] ?? ''),
                'state' => (string) ($order['delivery_state'] ?? ''),
                'country_iso2' => $this->resolveCountryIso2($order),
            ],
            'items' => isset($order['products']) && is_array($order['products'])
                ? $this->mapItems($order['products'])
                : [],
            'totals' => [
                'subtotal' => $totals['subtotal'],
                'shipping' => $totals['shipping'],
                'tax' => $totals['tax'],
                'discount' => $totals['discount'],
                'grand_total' => $totals['grand_total'],
            ],
            'currency' => (string) ($order['currency'] ?? 'EUR'),
            'payment_method' => (string) ($order['payment_method'] ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $order
     * @return array<string,mixed>|null
     */
    public function sendOrder(array $order): ?array
    {
        $payload = $this->mapOrderToGspedPayload($order);

        return $this->api->orders()->upsert($payload);
    }

    /**
     * @param array<string,mixed> $order
     * @return array<string,mixed>|null
     */
    public function createShipment(array $order): ?array
    {
        return $this->api->shipments()->createValidated($this->mapShipmentToGspedPayload($order));
    }

    /**
     * @param array<int,string> $shipmentIds
     * @return array<string,mixed>|null
     */
    public function confirmShipments(array $shipmentIds): ?array
    {
        return $this->api->shipments()->confirm($shipmentIds);
    }

    /**
     * Maps osCommerce order data to Gsped minimal /shipment payload.
     *
     * @param array<string,mixed> $order
     * @return array<string,mixed>
     */
    public function mapShipmentToGspedPayload(array $order): array
    {
        return [
            'client_id' => (int) ($order['gsped_client_id'] ?? $order['client_id'] ?? 0),
            'corriere' => (int) ($order['gsped_corriere'] ?? $order['corriere'] ?? 0),
            'servizio' => (int) ($order['gsped_servizio'] ?? $order['servizio'] ?? 0),
            'ddt_alpha' => (string) ($order['ddt_alpha'] ?? $order['orders_id'] ?? ''),
            'peso' => (float) ($order['shipment_weight'] ?? $order['peso'] ?? 0.5),
            'colli' => (int) ($order['shipment_colli'] ?? $order['colli'] ?? 1),
            'rcpt_name' => (string) ($order['delivery_name'] ?? ''),
            'rcpt_addr' => (string) ($order['delivery_street_address'] ?? ''),
            'rcpt_cap' => (string) ($order['delivery_postcode'] ?? ''),
            'rcpt_city' => (string) ($order['delivery_city'] ?? ''),
            'rcpt_prov' => (string) ($order['delivery_state'] ?? ''),
            'rcpt_country_code' => $this->resolveCountryIso2($order),
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $products
     * @return array<int,array<string,mixed>>
     */
    private function mapItems(array $products): array
    {
        $items = [];

        foreach ($products as $product) {
            $items[] = [
                'sku' => (string) ($product['products_model'] ?? ''),
                'name' => (string) ($product['products_name'] ?? ''),
                'qty' => (int) ($product['products_quantity'] ?? 1),
                'unit_price' => (float) ($product['final_price'] ?? $product['products_price'] ?? 0),
            ];
        }

        return $items;
    }

    /**
     * @return array{firstname:string,lastname:string}
     */
    private function splitFullName(string $fullName): array
    {
        $fullName = trim($fullName);

        if ($fullName === '') {
            return ['firstname' => '', 'lastname' => ''];
        }

        $parts = preg_split('/\s+/', $fullName);
        if (!is_array($parts) || $parts === []) {
            return ['firstname' => $fullName, 'lastname' => ''];
        }

        $firstname = (string) array_shift($parts);
        $lastname = implode(' ', $parts);

        return ['firstname' => $firstname, 'lastname' => $lastname];
    }

    private function normalizeDate(string $date): string
    {
        if ($date === '') {
            return date('c');
        }

        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return date('c');
        }

        return date('c', $timestamp);
    }

    /**
     * @param array<string,mixed> $order
     */
    private function resolveCountryIso2(array $order): string
    {
        if (!empty($order['delivery_country_iso2'])) {
            return (string) $order['delivery_country_iso2'];
        }

        $country = strtoupper((string) ($order['delivery_country'] ?? ''));
        if ($country === 'ITALIA' || $country === 'ITALY') {
            return 'IT';
        }

        return 'IT';
    }

    /**
     * @param array<string,mixed> $order
     */
    private function resolveServiceCode(array $order): string
    {
        if (!empty($order['shipping_method_code'])) {
            return (string) $order['shipping_method_code'];
        }

        $shippingMethod = (string) ($order['shipping_method'] ?? '');

        if (preg_match('/\[([^\]]+)\]/', $shippingMethod, $matches) === 1 && !empty($matches[1])) {
            return trim((string) $matches[1]);
        }

        return 'STANDARD';
    }

    /**
     * @param array<string,mixed> $order
     * @return array{subtotal:float,shipping:float,tax:float,discount:float,grand_total:float}
     */
    private function extractTotals(array $order): array
    {
        $default = [
            'subtotal' => (float) ($order['subtotal'] ?? 0),
            'shipping' => (float) ($order['shipping_cost'] ?? 0),
            'tax' => (float) ($order['tax'] ?? 0),
            'discount' => (float) ($order['discount'] ?? 0),
            'grand_total' => (float) ($order['total'] ?? 0),
        ];

        if (!isset($order['order_totals_rows']) || !is_array($order['order_totals_rows'])) {
            return $default;
        }

        $totals = $default;

        foreach ($order['order_totals_rows'] as $row) {
            if (!is_array($row)) {
                continue;
            }

            $class = (string) ($row['class'] ?? '');
            $value = isset($row['value']) ? (float) $row['value'] : 0.0;

            if ($class === 'ot_subtotal') {
                $totals['subtotal'] = $value;
            }

            if ($class === 'ot_shipping') {
                $totals['shipping'] = $value;
            }

            if ($class === 'ot_tax') {
                $totals['tax'] = $value;
            }

            if ($class === 'ot_discount' || $class === 'ot_coupon') {
                $totals['discount'] = $value;
            }

            if ($class === 'ot_total') {
                $totals['grand_total'] = $value;
            }
        }

        return $totals;
    }
}
