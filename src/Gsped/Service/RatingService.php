<?php

declare(strict_types=1);

namespace Gsped\Service;

/**
 * Comparative rating service (RateComparativa).
 *
 * Returns shipping cost estimates from all configured carriers for a given
 * shipment profile.
 *
 * Common query parameters for all three methods:
 *   colli              (int)    number of parcels
 *   peso               (float)  total weight in kg
 *   volume             (float)  optional — total volume in m³
 *   rcpt_addr          (string) recipient address
 *   rcpt_cap           (string) recipient postal code
 *   rcpt_city          (string) recipient city
 *   rcpt_prov          (string) recipient province / state
 *   rcpt_country_code  (string) ISO 3166-1 alpha-2 country code
 *   tipo_listino       (string) "passivo" | "attivo"
 *   invoiced_client_id (string) optional — override the billing client
 *   contrassegno       (float)  optional — cash-on-delivery amount
 *   valore             (float)  optional — declared value (insurance)
 */
final class RatingService extends AbstractService
{
    /**
     * Returns cost estimates from all available carriers.
     * GET /RateComparativa
     *
     * @param array<string,mixed> $params  See class docblock for accepted keys
     * @return array<string,mixed>|null
     */
    public function compare(array $params): ?array
    {
        return $this->call('GET', '/RateComparativa', $params);
    }

    /**
     * Returns only the cheapest carrier option.
     * GET /RateComparativa/lowest
     *
     * @param array<string,mixed> $params  Same keys as compare()
     * @return array<string,mixed>|null
     */
    public function lowest(array $params): ?array
    {
        return $this->call('GET', '/RateComparativa/lowest', $params);
    }

    /**
     * Returns only the fastest carrier option.
     * GET /RateComparativa/fastest
     *
     * @param array<string,mixed> $params  Same keys as compare()
     * @return array<string,mixed>|null
     */
    public function fastest(array $params): ?array
    {
        return $this->call('GET', '/RateComparativa/fastest', $params);
    }
}
