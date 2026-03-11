# Layer OOP Gsped REST API per osCommerce (PHP 7.1)

Questa cartella contiene un layer di comunicazione RESTful verso Gsped, progettato per essere facilmente integrato in progetti e-commerce basati su osCommerce (stack Apache, MySQL, PHP 7.1).

## Obiettivi

- Isolare la logica HTTP dal codice applicativo di osCommerce.
- Esporre servizi OOP chiari (`orders`, `shipments`).
- Gestire errori di trasporto e risposte HTTP non valide con eccezioni dedicate.
- Consentire estensioni rapide per nuovi endpoint Gsped.

## Struttura

- `src/autoload.php`: autoloader semplice (senza Composer).
- `src/Gsped/Config.php`: configurazione client API.
- `src/Gsped/Http/HttpClient.php`: client cURL JSON.
- `src/Gsped/GspedApi.php`: facade principale.
- `src/Gsped/Service/*`: servizi endpoint.
- `src/Gsped/Integration/OsCommerceGspedAdapter.php`: adapter da array ordine osCommerce a payload Gsped.
- `src/Gsped/Integration/OsCommerceOrderRepository.php`: loader dati da DB osCommerce (`orders`, `orders_products`, `orders_total`).
- `config/gsped.php.example`: esempio configurazione.
- `examples/oscommerce_integration_example.php`: esempio pratico.
- `examples/oscommerce_checkout_process_hook.php`: blocco pronto per `checkout_process.php`.

## Setup rapido

1. Copia `config/gsped.php.example` in `config/gsped.php`.
2. Imposta URL/API key/secret con i valori reali di Gsped.
3. Includi l'autoload nel tuo codice osCommerce:

```php
require_once DIR_FS_CATALOG . 'path/to/Gsped/src/autoload.php';
```

4. Inizializza il client:

```php
$configData = require DIR_FS_CATALOG . 'path/to/Gsped/config/gsped.php';

$config = new \Gsped\Config(
    $configData['base_url'],
    $configData['api_key'],
    isset($configData['api_secret']) ? $configData['api_secret'] : null,
    isset($configData['timeout']) ? (int) $configData['timeout'] : 30,
    isset($configData['headers']) && is_array($configData['headers']) ? $configData['headers'] : []
);

$api = new \Gsped\GspedApi($config);
$adapter = new \Gsped\Integration\OsCommerceGspedAdapter($api);
```

## Uso tipico in osCommerce

Quando un ordine viene confermato:

```php
$repository = new \Gsped\Integration\OsCommerceOrderRepository();
$orderData = $repository->loadByOrderId((int) $insert_id);

$adapter->sendOrder($orderData);
$shipment = $adapter->createShipment($orderData);

if (is_array($shipment) && isset($shipment['id'])) {
    $adapter->confirmShipments([(string) $shipment['id']]);
}
```

Il repository legge in automatico:

- `orders` (dati cliente, indirizzo, spedizione/pagamento)
- `orders_products` (righe prodotti)
- `orders_total` (totali tramite classi `ot_subtotal`, `ot_shipping`, `ot_tax`, `ot_discount/ot_coupon`, `ot_total`)

## Hook checkout_process.php

Usa direttamente il file di esempio `examples/oscommerce_checkout_process_hook.php`.

- Il blocco va inserito dopo la creazione ordine (quando `insert_id` e' disponibile).
- Invia ordine e crea spedizione.
- Controlla regole Gsped su risposta spedizione:
    - HTTP `400`: errori preliminari nel campo `error`.
    - HTTP `200` con `status = 0.6`: corriere ha rifiutato i dati.
    - HTTP `200` con `status = 0`: spedizione creata con successo.
- In caso di errore non blocca il checkout cliente e logga l'evento.

## Payload minimale spedizione Gsped

Il metodo `createShipment()` dell'adapter mappa il payload minimale richiesto da Gsped:

- `client_id`
- `corriere`
- `servizio`
- `ddt_alpha`
- `peso`
- `colli`
- `rcpt_name`
- `rcpt_addr`
- `rcpt_cap`
- `rcpt_city`
- `rcpt_prov`
- `rcpt_country_code`

Per `corriere` e `servizio` usa i codici ufficiali della pagina "Corrieri e servizi" di Gsped.

## Conferma spedizioni

Dopo la creazione spedizione, conferma l'affidamento al corriere con endpoint `/shipmentConfirm` passando il payload:

```json
{
    "id": ["12345", "12346"]
}
```

## Personalizzazione endpoint

I path API sono impostati come convenzione:

- `POST /orders`
- `GET /orders/{id}`
- `POST /shipments`
- `GET /shipments/{id}`
- `GET /shipments/{id}/label`

Se la tua istanza Gsped usa endpoint diversi, modifica i metodi in:

- `src/Gsped/Service/OrdersService.php`
- `src/Gsped/Service/ShipmentsService.php`

Se il payload richiesto da Gsped ha campi diversi, adatta la mappatura in:

- `src/Gsped/Integration/OsCommerceGspedAdapter.php`

## Gestione errori

- `Gsped\\Exception\\TransportException`: errori rete/cURL.
- `Gsped\\Exception\\HttpException`: risposte HTTP non 2xx.

Questo permette di gestire in osCommerce retry, log e fallback in modo centralizzato.
# gsped-sdk
# gsped-sdk
