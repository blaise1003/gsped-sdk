<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Gsped\Config;
use Gsped\Exception\GspedException;
use Gsped\GspedApi;
use Gsped\Integration\OsCommerceGspedAdapter;

$configData = require __DIR__ . '/../config/gsped.php';

$config = new Config(
    $configData['base_url'],
    $configData['api_key'],
    isset($configData['api_secret']) ? $configData['api_secret'] : null,
    isset($configData['timeout']) ? (int) $configData['timeout'] : 30,
    isset($configData['headers']) && is_array($configData['headers']) ? $configData['headers'] : []
);

$api = new GspedApi($config);
$adapter = new OsCommerceGspedAdapter($api);

// In produzione prendi questi dati dal DB osCommerce.
$order = [
    'orders_id' => 1001,
    'date_purchased' => '2026-03-11 10:30:00',
    'customers_name' => 'Mario Rossi',
    'customers_email_address' => 'cliente@example.com',
    'customers_telephone' => '+390123456789',
    'delivery_name' => 'Mario Rossi',
    'delivery_company' => '',
    'delivery_street_address' => 'Via Roma 10',
    'delivery_suburb' => 'Scala B',
    'delivery_postcode' => '20100',
    'delivery_city' => 'Milano',
    'delivery_state' => 'MI',
    'delivery_country' => 'Italia',
    'shipping_method' => 'Corriere espresso [BRT_STANDARD]',
    'payment_method' => 'Bonifico',
    'currency' => 'EUR',
    'gsped_client_id' => 390,
    'gsped_corriere' => 101,
    'gsped_servizio' => 0,
    'ddt_alpha' => 'rifmittente',
    'shipment_weight' => 1.2,
    'shipment_colli' => 1,
    'shipment_length' => 30,
    'shipment_width' => 20,
    'shipment_height' => 12,
    'order_totals_rows' => [
        ['class' => 'ot_subtotal', 'value' => 79.90],
        ['class' => 'ot_shipping', 'value' => 6.90],
        ['class' => 'ot_tax', 'value' => 0.00],
        ['class' => 'ot_total', 'value' => 86.80],
    ],
    'products' => [
        [
            'products_model' => 'SKU-001',
            'products_name' => 'Prodotto Demo',
            'products_quantity' => 1,
            'products_price' => 79.90,
        ],
    ],
];

try {
    $orderResult = $adapter->sendOrder($order);
    $shipmentResult = $adapter->createShipment($order);
    if (is_array($shipmentResult) && isset($shipmentResult['id'])) {
        $adapter->confirmShipments([(string) $shipmentResult['id']]);
    }

    echo "Ordine inviato con successo\n";
    echo json_encode($orderResult, JSON_PRETTY_PRINT) . "\n\n";

    echo "Spedizione creata con successo\n";
    echo json_encode($shipmentResult, JSON_PRETTY_PRINT) . "\n";
} catch (GspedException $exception) {
    echo 'Errore integrazione Gsped: ' . $exception->getMessage() . "\n";
}
