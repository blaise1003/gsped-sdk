<?php

declare(strict_types=1);

/**
 * Esempio di integrazione in checkout_process.php (osCommerce).
 *
 * Inserisci questo blocco dopo la creazione ordine (quando hai $insert_id).
 */

require_once DIR_FS_CATALOG . 'ext/gsped/src/autoload.php';

use Gsped\Config;
use Gsped\Exception\CarrierRejectionException;
use Gsped\Exception\GspedException;
use Gsped\Exception\ShipmentValidationException;
use Gsped\Integration\OsCommerceGspedAdapter;
use Gsped\Integration\OsCommerceOrderRepository;
use Gsped\GspedApi;

$configData = require DIR_FS_CATALOG . 'ext/gsped/config/gsped.php';

$config = new Config(
    $configData['base_url'],
    $configData['api_key'],
    isset($configData['api_secret']) ? $configData['api_secret'] : null,
    isset($configData['timeout']) ? (int) $configData['timeout'] : 30,
    isset($configData['headers']) && is_array($configData['headers']) ? $configData['headers'] : []
);

$api = new GspedApi($config);
$adapter = new OsCommerceGspedAdapter($api);
$repository = new OsCommerceOrderRepository();

$orderId = isset($insert_id) ? (int) $insert_id : 0;

if ($orderId > 0) {
    try {
        $orderData = $repository->loadByOrderId($orderId);

        // 1) Allinea l'ordine sul sistema logistico
        $adapter->sendOrder($orderData);

        // 2) Crea spedizione: HTTP 400 => pre-check KO, HTTP 200 + status 0.6 => rifiuto corriere.
        $shipment = $adapter->createShipment($orderData);

        // 3) Conferma spedizione affidata al corriere con l'id restituito da /shipment.
        if (is_array($shipment) && isset($shipment['id']) && $shipment['id'] !== '') {
            $adapter->confirmShipments([(string) $shipment['id']]);
        }

        if (function_exists('tep_db_query') && is_array($shipment)) {
            $tracking = isset($shipment['tracking_number']) ? (string) $shipment['tracking_number'] : '';
            if ($tracking !== '') {
                $ordersTable = defined('TABLE_ORDERS') ? (string) constant('TABLE_ORDERS') : 'orders';
                tep_db_query(
                    "UPDATE {$ordersTable} SET comments = CONCAT(IFNULL(comments,''), '\\n[GSPED] Tracking: " .
                    tep_db_input($tracking) . "') WHERE orders_id = " . (int) $orderId
                );
            }
        }
    } catch (ShipmentValidationException $exception) {
        error_log('[GSPED] Order #' . $orderId . ' validation error: ' . $exception->getMessage());
        // Non bloccare checkout cliente in caso di validazione KO.
    } catch (CarrierRejectionException $exception) {
        error_log('[GSPED] Order #' . $orderId . ' carrier reject: ' . $exception->getMessage());
        // Non bloccare checkout cliente in caso di rifiuto corriere.
    } catch (GspedException $exception) {
        if (defined('STORE_PAGE_PARSE_TIME_LOG') && STORE_PAGE_PARSE_TIME_LOG === 'true') {
            error_log('[GSPED] Order #' . $orderId . ' error: ' . $exception->getMessage());
        }
        // Non bloccare checkout cliente in caso di errore integrazione.
    } catch (\Exception $exception) {
        error_log('[GSPED] Unexpected error for order #' . $orderId . ': ' . $exception->getMessage());
    }
}
