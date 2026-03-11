<?php

declare(strict_types=1);

namespace Gsped\Integration;

use RuntimeException;

final class OsCommerceOrderRepository
{
    /**
     * Loads order aggregate from osCommerce tables: orders, orders_products, orders_total.
     *
     * @return array<string,mixed>
     */
    public function loadByOrderId(int $orderId): array
    {
        if (!function_exists('tep_db_query') || !function_exists('tep_db_fetch_array')) {
            throw new RuntimeException('osCommerce DB functions are not available.');
        }

        $ordersTable = defined('TABLE_ORDERS') ? (string) constant('TABLE_ORDERS') : 'orders';
        $productsTable = defined('TABLE_ORDERS_PRODUCTS') ? (string) constant('TABLE_ORDERS_PRODUCTS') : 'orders_products';
        $totalsTable = defined('TABLE_ORDERS_TOTAL') ? (string) constant('TABLE_ORDERS_TOTAL') : 'orders_total';

        $orderIdSql = (int) $orderId;

        $orderQuery = tep_db_query("SELECT * FROM {$ordersTable} WHERE orders_id = {$orderIdSql} LIMIT 1");
        $orderRow = tep_db_fetch_array($orderQuery);

        if (!is_array($orderRow) || $orderRow === []) {
            throw new RuntimeException('Order not found: ' . $orderIdSql);
        }

        $products = [];
        $productsQuery = tep_db_query("SELECT * FROM {$productsTable} WHERE orders_id = {$orderIdSql}");
        while ($productRow = tep_db_fetch_array($productsQuery)) {
            if (is_array($productRow)) {
                $products[] = $productRow;
            }
        }

        $totalsRows = [];
        $totalsQuery = tep_db_query("SELECT * FROM {$totalsTable} WHERE orders_id = {$orderIdSql} ORDER BY sort_order ASC");
        while ($totalRow = tep_db_fetch_array($totalsQuery)) {
            if (is_array($totalRow)) {
                $totalsRows[] = $totalRow;
            }
        }

        return [
            'orders_id' => (int) $orderRow['orders_id'],
            'date_purchased' => (string) ($orderRow['date_purchased'] ?? date('Y-m-d H:i:s')),
            'customers_email_address' => (string) ($orderRow['customers_email_address'] ?? ''),
            'customers_telephone' => (string) ($orderRow['customers_telephone'] ?? ''),
            'customers_name' => (string) ($orderRow['customers_name'] ?? ''),
            'delivery_name' => (string) ($orderRow['delivery_name'] ?? ''),
            'delivery_company' => (string) ($orderRow['delivery_company'] ?? ''),
            'delivery_street_address' => (string) ($orderRow['delivery_street_address'] ?? ''),
            'delivery_suburb' => (string) ($orderRow['delivery_suburb'] ?? ''),
            'delivery_postcode' => (string) ($orderRow['delivery_postcode'] ?? ''),
            'delivery_city' => (string) ($orderRow['delivery_city'] ?? ''),
            'delivery_state' => (string) ($orderRow['delivery_state'] ?? ''),
            'delivery_country' => (string) ($orderRow['delivery_country'] ?? ''),
            'shipping_method' => (string) ($orderRow['shipping_method'] ?? ''),
            'payment_method' => (string) ($orderRow['payment_method'] ?? ''),
            'currency' => (string) ($orderRow['currency'] ?? 'EUR'),
            'products' => $products,
            'order_totals_rows' => $totalsRows,
        ];
    }
}
