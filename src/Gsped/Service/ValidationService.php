<?php

declare(strict_types=1);

namespace Gsped\Service;

/**
 * Validation utilities.
 *
 * Validates fiscal identifiers (TIN / VAT numbers) against the Gsped API,
 * which in turn calls authoritative external registries.
 */
final class ValidationService extends AbstractService
{
    /**
     * Validates a Tax Identification Number (codice fiscale / TIN).
     * POST /validation/tin
     *
     * Request body:
     *   country_code  (string, required) — ISO 3166-1 alpha-2, e.g. "IT"
     *   tin           (string, required) — numeric/alphanumeric fiscal code
     *
     * Response contains:
     *   result.isValid                (bool)
     *   result.infos.countryCode      (string)
     *   result.infos.validStructure   (bool)
     *   result.infos.validSyntax      (bool)
     *
     * @return array<string,mixed>|null
     */
    public function validateTin(string $countryCode, string $tin): ?array
    {
        return $this->call('POST', '/validation/tin', [], [
            'country_code' => $countryCode,
            'tin'          => $tin,
        ]);
    }

    /**
     * Validates a VAT number via the VIES European registry.
     * POST /validation/vat
     *
     * Request body:
     *   country_code  (string, required) — ISO 3166-1 alpha-2, e.g. "IT"
     *   vat           (string, required) — VAT number without country prefix
     *
     * Response contains:
     *   result.isValid         (bool)
     *   result.infos.name      (string) — company name from registry
     *   result.infos.address   (string) — registered address from registry
     *
     * @return array<string,mixed>|null
     */
    public function validateVat(string $countryCode, string $vat): ?array
    {
        return $this->call('POST', '/validation/vat', [], [
            'country_code' => $countryCode,
            'vat'          => $vat,
        ]);
    }
}
