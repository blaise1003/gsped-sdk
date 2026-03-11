<?php

declare(strict_types=1);

/**
 * Gsped API — Test Suite
 *
 * Tests every public method of every service class.
 * Zero real HTTP calls: a MockHttpClient is injected via Reflection.
 *
 * Usage:
 *   php tests/GspedApiTest.php
 *
 * Exit code 0 = all passed, 1 = one or more failures.
 */

require_once __DIR__ . '/../src/autoload.php';

use Gsped\Config;
use Gsped\Http\HttpClient;
use Gsped\Http\HttpResponse;
use Gsped\Service\AbstractService;
use Gsped\Service\ShipmentsService;
use Gsped\Service\OrdersService;
use Gsped\Service\OrderToShipmentService;
use Gsped\Service\RatingService;
use Gsped\Service\TransactionalEmailService;
use Gsped\Service\ValidationService;
use Gsped\Exception\ShipmentValidationException;
use Gsped\Exception\CarrierRejectionException;
use Gsped\Exception\HttpException;

// =============================================================================
// MockHttpClient
// Records every request() call and returns a preset HttpResponse.
// Injected into services via ReflectionProperty — no cURL, no network.
// =============================================================================

class MockHttpClient
{
    /** @var array<int,array<string,mixed>> */
    public $calls = [];

    /** @var int */
    public $statusCode = 200;

    /** @var array<string,mixed> */
    public $data = [];

    /**
     * @param array<string,mixed> $data
     */
    public function preset(int $statusCode, array $data): self
    {
        $this->statusCode = $statusCode;
        $this->data = $data;
        return $this;
    }

    /**
     * @param array<string,mixed>      $query
     * @param array<string,mixed>|null $body
     * @param array<string,string>     $headers
     */
    public function request(
        string $method,
        string $endpoint,
        array $query = [],
        ?array $body = null,
        array $headers = []
    ): HttpResponse {
        $this->calls[] = compact('method', 'endpoint', 'query', 'body', 'headers');
        $json   = (string) json_encode($this->data);
        $parsed = $this->data !== [] ? $this->data : null;
        return new HttpResponse($this->statusCode, $json, $parsed);
    }

    /**
     * Returns the last recorded call, or an empty array if none.
     *
     * @return array<string,mixed>
     */
    public function last(): array
    {
        $last = end($this->calls);
        return $last !== false ? $last : [];
    }
}

// =============================================================================
// Test infrastructure helpers
// =============================================================================

function createConfig(): Config
{
    return new Config('https://api.gsped.it/sandbox', 'test-api-key', 'test-secret');
}

/**
 * Instantiates a service and injects a fresh MockHttpClient via Reflection.
 *
 * @return array  [0 => service instance, 1 => MockHttpClient]
 */
function makeService(string $class): array
{
    $service = new $class(new HttpClient(createConfig()));
    $mock    = new MockHttpClient();
    $prop    = new ReflectionProperty(AbstractService::class, 'httpClient');
    $prop->setAccessible(true);
    $prop->setValue($service, $mock);
    return [$service, $mock];
}

/** Assert strict equality. */
function eq($actual, $expected, string $label = ''): void
{
    if ($actual !== $expected) {
        throw new RuntimeException(
            ($label !== '' ? "[$label] " : '')
            . 'Expected ' . json_encode($expected) . ', got ' . json_encode($actual)
        );
    }
}

/** Assert strict boolean true. */
function ok(bool $cond, string $msg = ''): void
{
    if (!$cond) {
        throw new RuntimeException($msg !== '' ? $msg : 'Assertion failed');
    }
}

/**
 * Assert that the callable throws an instance of the given exception class.
 * Fails (throws RuntimeException) if nothing is thrown or the wrong type is thrown.
 */
function expectException(string $exClass, callable $fn, string $label = ''): void
{
    $caught = null;
    try {
        $fn();
    } catch (Throwable $e) {
        $caught = $e;
    }

    if ($caught === null) {
        throw new RuntimeException(
            ($label !== '' ? "[$label] " : '')
            . "Expected $exClass to be thrown, but nothing was thrown"
        );
    }

    if (!($caught instanceof $exClass)) {
        throw new RuntimeException(
            ($label !== '' ? "[$label] " : '')
            . "Expected $exClass, got " . get_class($caught) . ': ' . $caught->getMessage()
        );
    }
}

// =============================================================================
// TestRunner
// =============================================================================

class TestRunner
{
    /** @var int */
    private $passed = 0;

    /** @var int */
    private $failed = 0;

    public function group(string $name): void
    {
        echo "\n$name\n" . str_repeat('?', strlen($name)) . "\n";
    }

    public function it(string $name, callable $test): void
    {
        try {
            $test();
            echo "  \xE2\x9C\x94  $name\n";
            $this->passed++;
        } catch (Throwable $e) {
            echo "  \xE2\x9C\x97  $name\n";
            echo '      ' . $e->getMessage() . "\n";
            $this->failed++;
        }
    }

    /** Prints summary and returns exit code (0 = ok, 1 = failures). */
    public function summary(): int
    {
        $total = $this->passed + $this->failed;
        echo "\n" . str_repeat('=', 52) . "\n";
        if ($this->failed === 0) {
            echo "All {$total} tests passed\n";
        } else {
            echo "{$this->passed}/{$total} passed, {$this->failed} FAILED\n";
        }
        return $this->failed > 0 ? 1 : 0;
    }
}

$t = new TestRunner();

// =============================================================================
// ShipmentsService
// =============================================================================

$t->group('ShipmentsService::createValidated()');

$t->it('returns data on HTTP 200 + status 0 + id present', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['status' => 0, 'id' => 'SHP001', 'label' => 'base64==']);
    $result = $svc->createValidated(['rcpt_name' => 'Mario Rossi']);
    $last   = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/shipment');
    eq($last['body'], ['rcpt_name' => 'Mario Rossi']);
    eq($result['id'], 'SHP001');
});

$t->it('throws ShipmentValidationException on HTTP 400', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(400, ['error' => 'missing rcpt_name']);
    expectException(
        ShipmentValidationException::class,
        function () use ($svc) { $svc->createValidated([]); }
    );
});

$t->it('throws CarrierRejectionException on HTTP 200 + status 0.6', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['status' => 0.6, 'error' => 'bad delivery address']);
    expectException(
        CarrierRejectionException::class,
        function () use ($svc) { $svc->createValidated(['rcpt_name' => 'Mario']); }
    );
});

$t->it('throws ShipmentValidationException when status is unexpected (e.g. 1)', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['status' => 1]);
    expectException(
        ShipmentValidationException::class,
        function () use ($svc) { $svc->createValidated(['rcpt_name' => 'Mario']); }
    );
});

$t->it('throws ShipmentValidationException when id is absent in success response', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['status' => 0]);   // no 'id' key
    expectException(
        ShipmentValidationException::class,
        function () use ($svc) { $svc->createValidated(['rcpt_name' => 'Mario']); }
    );
});

$t->it('throws HttpException on unexpected HTTP status (e.g. 500)', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(500, []);
    expectException(
        HttpException::class,
        function () use ($svc) { $svc->createValidated(['rcpt_name' => 'Mario']); }
    );
});

$t->group('ShipmentsService::create()');

$t->it('create() is an alias for createValidated()', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['status' => 0, 'id' => 'SHP002']);
    $svc->create(['rcpt_name' => 'Luca']);
    eq($mock->last()['method'], 'POST');
    eq($mock->last()['endpoint'], '/shipment');
});

$t->group('ShipmentsService::confirm()');

$t->it('POST /shipmentConfirm wraps ids in body array', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['confirmed' => 2]);
    $svc->confirm(['SHP001', 'SHP002']);
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/shipmentConfirm');
    eq($last['body'], ['id' => ['SHP001', 'SHP002']]);
});

$t->it('throws ShipmentValidationException when ids array is empty', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    expectException(
        ShipmentValidationException::class,
        function () use ($svc) { $svc->confirm([]); }
    );
});

$t->group('ShipmentsService::getById()');

$t->it('GET /shipment/{id}', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['id' => 'SHP001']);
    $svc->getById('SHP001');
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/shipment/SHP001');
});

$t->it('URL-encodes special characters in shipment id', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['id' => 'X']);
    $svc->getById('SHP 001/test');
    ok(strpos($mock->last()['endpoint'], rawurlencode('SHP 001/test')) !== false);
});

$t->group('ShipmentsService::getLabel()');

$t->it('GET /shipmentLabel/{id}', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['label' => 'base64==']);
    $svc->getLabel('SHP001');
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/shipmentLabel/SHP001');
});

$t->group('ShipmentsService::list()');

$t->it('GET /shipmentList with no filters sends empty query', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['data' => []]);
    $svc->list();
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/shipmentList');
    eq($last['query'], []);
});

$t->it('GET /shipmentList forwards filter params as query', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['data' => []]);
    $filters = ['date_from' => '2024-01-01', 'limit' => 50];
    $svc->list($filters);
    eq($mock->last()['query'], $filters);
});

$t->group('ShipmentsService::cancel()');

$t->it('POST /shipmentDelete wraps id in array body', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['deleted' => true]);
    $svc->cancel('SHP001');
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/shipmentDelete');
    eq($last['body'], ['id' => ['SHP001']]);
});

$t->group('ShipmentsService::patch()');

$t->it('PATCH /shipment/{id} sends only the changed fields', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['updated' => true]);
    $svc->patch('SHP001', ['rcpt_phone' => '3331234567']);
    $last = $mock->last();
    eq($last['method'], 'PATCH');
    eq($last['endpoint'], '/shipment/SHP001');
    eq($last['body'], ['rcpt_phone' => '3331234567']);
});

$t->group('ShipmentsService::getByDdtNum()');

$t->it('GET /ShipmentByDdtnum passes filters as query params', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['data' => []]);
    $svc->getByDdtNum(['ddt_num' => '12345']);
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/ShipmentByDdtnum');
    eq($last['query'], ['ddt_num' => '12345']);
});

$t->group('ShipmentsService::getByDdtAlpha()');

$t->it('GET /ShipmentByDdtalpha passes filters as query params', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['data' => []]);
    $svc->getByDdtAlpha(['ddt_alpha' => 'REF001']);
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/ShipmentByDdtalpha');
    eq($last['query'], ['ddt_alpha' => 'REF001']);
});

$t->group('ShipmentsService::confirmByDdtNum()');

$t->it('POST /ShipmentConfirmByDdtnum', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['confirmed' => true]);
    $svc->confirmByDdtNum(['ddt_num' => '12345']);
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/ShipmentConfirmByDdtnum');
    eq($last['body'], ['ddt_num' => '12345']);
});

$t->group('ShipmentsService::getReferences()');

$t->it('GET /ShipmentReferences with id filter', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['refs' => []]);
    $svc->getReferences(['id' => 'SHP001']);
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/ShipmentReferences');
    eq($last['query'], ['id' => 'SHP001']);
});

$t->group('ShipmentsService::pickup()');

$t->it('GET /pickup when method=GET (default)', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['pickups' => []]);
    $svc->pickup('GET', ['date' => '2024-01-15']);
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/pickup');
    eq($last['query'], ['date' => '2024-01-15']);
});

$t->it('POST /pickup when method=POST sends payload as body', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['id' => 'PU001']);
    $payload = ['carrier' => 'BRT', 'date' => '2024-01-20'];
    $svc->pickup('POST', $payload);
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/pickup');
    eq($last['body'], $payload);
});

$t->group('ShipmentsService::getPod()');

$t->it('GET /POD/{id}', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['pod' => 'signed.pdf']);
    $svc->getPod('SHP001');
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/POD/SHP001');
});

$t->group('ShipmentsService::tracking()');

$t->it('GET /tracking with id filter', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['events' => []]);
    $svc->tracking(['id' => 'SHP001']);
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/tracking');
    eq($last['query'], ['id' => 'SHP001']);
});

$t->it('GET /tracking without filters sends empty query', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['events' => []]);
    $svc->tracking();
    eq($mock->last()['query'], []);
});

$t->group('ShipmentsService::reprint()');

$t->it('POST /reprint/{id}', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['label' => 'base64==']);
    $svc->reprint('SHP001');
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/reprint/SHP001');
});

$t->group('ShipmentsService::reprintByReference()');

$t->it('POST /reprintByReference', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['label' => 'base64==']);
    $svc->reprintByReference(['reference' => 'REF001']);
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/reprintByReference');
    eq($last['body'], ['reference' => 'REF001']);
});

$t->group('ShipmentsService::refreshQr()');

$t->it('POST /shipment/refreshQr/{id}', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['qr_url' => 'https://cdn.gsped.it/qr/SHP001']);
    $svc->refreshQr('SHP001');
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/shipment/refreshQr/SHP001');
});

$t->group('ShipmentsService::addParcel()');

$t->it('POST /Parcels sends full payload as body', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['collo_id' => 'PCL001']);
    $payload = ['id_sped' => 'SHP001', 'collo' => ['peso' => 2.5, 'altezza' => 20]];
    $svc->addParcel($payload);
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/Parcels');
    eq($last['body'], $payload);
});

$t->group('ShipmentsService::removeParcel()');

$t->it('DELETE /Parcels sends id_sped in body', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['deleted' => true]);
    $svc->removeParcel('SHP001');
    $last = $mock->last();
    eq($last['method'], 'DELETE');
    eq($last['endpoint'], '/Parcels');
    eq($last['body'], ['id_sped' => 'SHP001']);
});

$t->group('ShipmentsService::closeDoc()');

$t->it('POST /closeDoc', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['closed' => true]);
    $svc->closeDoc(['ddt_num' => '12345']);
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/closeDoc');
    eq($last['body'], ['ddt_num' => '12345']);
});

$t->group('ShipmentsService::createFromCourier()');

$t->it('POST /ShipmentFromCourier sends payload as body', function () {
    [$svc, $mock] = makeService(ShipmentsService::class);
    $mock->preset(200, ['id' => 'SHP999']);
    $payload = ['carrier_code' => 'BRT', 'tracking_number' => 'BRT0099887766'];
    $svc->createFromCourier($payload);
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/ShipmentFromCourier');
    eq($last['body'], $payload);
});

// =============================================================================
// OrdersService
// =============================================================================

$t->group('OrdersService::upsert()');

$t->it('POST /orders sends full payload', function () {
    [$svc, $mock] = makeService(OrdersService::class);
    $mock->preset(200, ['id' => 'ORD001', 'status' => 1]);
    $payload = ['order_ref' => 'ORD001', 'client_id' => 'CLI01', 'packages' => 1];
    $svc->upsert($payload);
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/orders');
    eq($last['body'], $payload);
});

$t->group('OrdersService::getById()');

$t->it('GET /orders/{id}', function () {
    [$svc, $mock] = makeService(OrdersService::class);
    $mock->preset(200, ['id' => 'ORD001']);
    $svc->getById('ORD001');
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/orders/ORD001');
    eq($last['query'], []);
});

$t->group('OrdersService::list()');

$t->it('GET /orders without filters', function () {
    [$svc, $mock] = makeService(OrdersService::class);
    $mock->preset(200, ['data' => []]);
    $svc->list();
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/orders');
    eq($last['query'], []);
});

$t->it('GET /orders passes filters as query params', function () {
    [$svc, $mock] = makeService(OrdersService::class);
    $mock->preset(200, ['data' => []]);
    $filters = ['status' => 'pending', 'limit' => 20];
    $svc->list($filters);
    eq($mock->last()['query'], $filters);
});

$t->group('OrdersService::update()');

$t->it('PATCH /orders/{id} sends patch data as body', function () {
    [$svc, $mock] = makeService(OrdersService::class);
    $mock->preset(200, ['updated' => true]);
    $svc->update('ORD001', ['status' => 'shipped']);
    $last = $mock->last();
    eq($last['method'], 'PATCH');
    eq($last['endpoint'], '/orders/ORD001');
    eq($last['body'], ['status' => 'shipped']);
});

// =============================================================================
// OrderToShipmentService
// =============================================================================

$t->group('OrderToShipmentService::create()');

$t->it('POST /OrderToShipment sends required fields', function () {
    [$svc, $mock] = makeService(OrderToShipmentService::class);
    $mock->preset(200, ['status' => 1, 'order_ref' => 'ORD001', 'label_pdf' => ['base64==']]);
    $payload = ['client_id' => 'CLI01', 'order_ref' => 'ORD001', 'packages' => 1, 'weight' => 1.5];
    $result  = $svc->create($payload);
    $last    = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/OrderToShipment');
    eq($last['body'], $payload);
    eq($result['order_ref'], 'ORD001');
});

$t->it('POST /OrderToShipment accepts optional platform field', function () {
    [$svc, $mock] = makeService(OrderToShipmentService::class);
    $mock->preset(200, ['status' => 1, 'order_ref' => 'ORD002']);
    $payload = [
        'client_id' => 'CLI01',
        'order_ref' => 'ORD002',
        'packages'  => 2,
        'weight'    => 3.0,
        'platform'  => 'oscommerce',
    ];
    $svc->create($payload);
    eq($mock->last()['body'], $payload);
});

// =============================================================================
// RatingService
// =============================================================================

$t->group('RatingService::compare()');

$t->it('GET /RateComparativa sends all params as query string', function () {
    [$svc, $mock] = makeService(RatingService::class);
    $mock->preset(200, ['rates' => []]);
    $params = ['colli' => 1, 'peso' => 2.0, 'rcpt_country_code' => 'IT', 'tipo_listino' => 'passivo'];
    $svc->compare($params);
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/RateComparativa');
    eq($last['query'], $params);
});

$t->group('RatingService::lowest()');

$t->it('GET /RateComparativa/lowest', function () {
    [$svc, $mock] = makeService(RatingService::class);
    $mock->preset(200, ['carrier' => 'BRT', 'cost' => 4.50]);
    $params = ['colli' => 1, 'peso' => 1.0, 'rcpt_country_code' => 'IT'];
    $svc->lowest($params);
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/RateComparativa/lowest');
    eq($last['query'], $params);
});

$t->group('RatingService::fastest()');

$t->it('GET /RateComparativa/fastest', function () {
    [$svc, $mock] = makeService(RatingService::class);
    $mock->preset(200, ['carrier' => 'DHL', 'days' => 1]);
    $params = ['colli' => 1, 'peso' => 1.0, 'rcpt_country_code' => 'DE'];
    $svc->fastest($params);
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/RateComparativa/fastest');
    eq($last['query'], $params);
});

// =============================================================================
// TransactionalEmailService
// =============================================================================

$t->group('TransactionalEmailService::get()');

$t->it('GET /transactionalEmail lists all templates when id is null', function () {
    [$svc, $mock] = makeService(TransactionalEmailService::class);
    $mock->preset(200, ['data' => []]);
    $svc->get();
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/transactionalEmail');
});

$t->it('GET /transactionalEmail/{id} fetches single template', function () {
    [$svc, $mock] = makeService(TransactionalEmailService::class);
    $mock->preset(200, ['id' => 'TMPL001', 'descrizione' => 'Spedito']);
    $svc->get('TMPL001');
    $last = $mock->last();
    eq($last['method'], 'GET');
    eq($last['endpoint'], '/transactionalEmail/TMPL001');
});

$t->group('TransactionalEmailService::create()');

$t->it('POST /transactionalEmail sends full template payload', function () {
    [$svc, $mock] = makeService(TransactionalEmailService::class);
    $mock->preset(200, ['id' => 'TMPL002']);
    $payload = [
        'descrizione' => 'Spedito',
        'motore'      => 'gsped',
        'from'        => 'noreply@shop.it',
        'statuses'    => ['DELIVERED'],
        'subject'     => 'Il tuo ordine e stato spedito',
    ];
    $svc->create($payload);
    $last = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/transactionalEmail');
    eq($last['body'], $payload);
});

$t->group('TransactionalEmailService::update()');

$t->it('PUT /transactionalEmail/{id} sends updated payload', function () {
    [$svc, $mock] = makeService(TransactionalEmailService::class);
    $mock->preset(200, ['updated' => true]);
    $update = ['descrizione' => 'Nuovo nome', 'from' => 'info@shop.it'];
    $svc->update('TMPL001', $update);
    $last = $mock->last();
    eq($last['method'], 'PUT');
    eq($last['endpoint'], '/transactionalEmail/TMPL001');
    eq($last['body'], $update);
});

$t->group('TransactionalEmailService::delete()');

$t->it('DELETE /transactionalEmail/{id}', function () {
    [$svc, $mock] = makeService(TransactionalEmailService::class);
    $mock->preset(200, ['deleted' => true]);
    $svc->delete('TMPL001');
    $last = $mock->last();
    eq($last['method'], 'DELETE');
    eq($last['endpoint'], '/transactionalEmail/TMPL001');
    eq($last['body'], null);
});

// =============================================================================
// ValidationService
// =============================================================================

$t->group('ValidationService::validateTin()');

$t->it('POST /validation/tin — sends country_code + tin in body', function () {
    [$svc, $mock] = makeService(ValidationService::class);
    $mock->preset(200, ['result' => ['isValid' => true]]);
    $result = $svc->validateTin('IT', 'RSSMRA85M01H501Z');
    $last   = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/validation/tin');
    eq($last['body'], ['country_code' => 'IT', 'tin' => 'RSSMRA85M01H501Z']);
    ok($result['result']['isValid'] === true);
});

$t->it('POST /validation/tin — works for other country codes', function () {
    [$svc, $mock] = makeService(ValidationService::class);
    $mock->preset(200, ['result' => ['isValid' => false]]);
    $svc->validateTin('DE', 'INVALID123');
    eq($mock->last()['body']['country_code'], 'DE');
    eq($mock->last()['body']['tin'], 'INVALID123');
});

$t->group('ValidationService::validateVat()');

$t->it('POST /validation/vat — sends country_code + vat in body', function () {
    [$svc, $mock] = makeService(ValidationService::class);
    $mock->preset(200, ['result' => ['isValid' => true, 'infos' => ['name' => 'Acme Srl']]]);
    $result = $svc->validateVat('IT', '12345678901');
    $last   = $mock->last();
    eq($last['method'], 'POST');
    eq($last['endpoint'], '/validation/vat');
    eq($last['body'], ['country_code' => 'IT', 'vat' => '12345678901']);
    eq($result['result']['infos']['name'], 'Acme Srl');
});

$t->it('POST /validation/vat — works without country prefix in vat number', function () {
    [$svc, $mock] = makeService(ValidationService::class);
    $mock->preset(200, ['result' => ['isValid' => true]]);
    $svc->validateVat('FR', '87524172699');
    eq($mock->last()['body']['country_code'], 'FR');
    eq($mock->last()['body']['vat'], '87524172699');
});

// =============================================================================
// GspedApi facade
// =============================================================================

$t->group('GspedApi — service factory methods');

$t->it('shipments() returns ShipmentsService instance', function () {
    $api = new \Gsped\GspedApi(createConfig());
    ok($api->shipments() instanceof ShipmentsService);
});

$t->it('orders() returns OrdersService instance', function () {
    $api = new \Gsped\GspedApi(createConfig());
    ok($api->orders() instanceof OrdersService);
});

$t->it('orderToShipment() returns OrderToShipmentService instance', function () {
    $api = new \Gsped\GspedApi(createConfig());
    ok($api->orderToShipment() instanceof OrderToShipmentService);
});

$t->it('rating() returns RatingService instance', function () {
    $api = new \Gsped\GspedApi(createConfig());
    ok($api->rating() instanceof RatingService);
});

$t->it('transactionalEmail() returns TransactionalEmailService instance', function () {
    $api = new \Gsped\GspedApi(createConfig());
    ok($api->transactionalEmail() instanceof TransactionalEmailService);
});

$t->it('validation() returns ValidationService instance', function () {
    $api = new \Gsped\GspedApi(createConfig());
    ok($api->validation() instanceof ValidationService);
});

$t->it('same service instance is returned on repeated calls', function () {
    $api = new \Gsped\GspedApi(createConfig());
    ok($api->shipments() === $api->shipments(), 'shipments() should return same instance');
    ok($api->rating() === $api->rating(), 'rating() should return same instance');
});

$t->group('GspedApi::request()');

$t->it('delegates to HttpClient and returns HttpResponse on 2xx', function () {
    $api  = new \Gsped\GspedApi(createConfig());
    $mock = new MockHttpClient();
    $mock->preset(200, ['hello' => 'world']);
    $ref  = new ReflectionProperty(\Gsped\GspedApi::class, 'httpClient');
    $ref->setAccessible(true);
    $ref->setValue($api, $mock);

    $response = $api->request('GET', '/shipmentList', ['limit' => 5]);
    ok($response instanceof HttpResponse);
    eq($response->getStatusCode(), 200);
    eq($mock->last()['method'], 'GET');
    eq($mock->last()['endpoint'], '/shipmentList');
    eq($mock->last()['query'], ['limit' => 5]);
    eq($mock->last()['body'], null);
});

$t->it('throws HttpException on non-2xx response', function () {
    $api  = new \Gsped\GspedApi(createConfig());
    $mock = new MockHttpClient();
    $mock->preset(404, ['error' => 'not found']);
    $ref  = new ReflectionProperty(\Gsped\GspedApi::class, 'httpClient');
    $ref->setAccessible(true);
    $ref->setValue($api, $mock);

    expectException(
        HttpException::class,
        function () use ($api) { $api->request('GET', '/shipment/MISSING'); }
    );
});

$t->it('passes extra headers through to HttpClient', function () {
    $api  = new \Gsped\GspedApi(createConfig());
    $mock = new MockHttpClient();
    $mock->preset(200, ['ok' => true]);
    $ref  = new ReflectionProperty(\Gsped\GspedApi::class, 'httpClient');
    $ref->setAccessible(true);
    $ref->setValue($api, $mock);

    $api->request('POST', '/shipmentConfirm', [], ['id' => ['SHP001']], ['X-Custom' => 'value']);
    eq($mock->last()['headers']['X-Custom'], 'value');
});

// =============================================================================
// Exit
// =============================================================================

exit($t->summary());
