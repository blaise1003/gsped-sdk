<?php

declare(strict_types=1);

namespace Gsped\Service;

/**
 * Transactional email templates management.
 * Endpoint family: /transactionalEmail
 *
 * Templates are triggered automatically by Gsped when a shipment reaches
 * a configured status. Each template can use either the Gsped built-in
 * mailer or Mailchimp Transactional (Mandrill).
 *
 * Payload fields for create() / update():
 *   descrizione        (string, required) — template display name
 *   motore             (string, required) — "gsped" | "mailchimp"
 *   from               (string)           — sender email
 *   corrieri           (string[])         — restrict to these carrier codes
 *   statuses           (string[])         — trigger on these shipment statuses
 *   order_type_reference (string)         — restrict to this order type
 *   subject            (string)           — email subject line
 *   to                 (string)           — recipient (can use template vars)
 *   cc                 (string)           — CC address
 *   bcc                (string)           — BCC address
 *   apikey             (string)           — Mailchimp API key (when motore=mailchimp)
 *   template_slug      (string)           — Mailchimp template slug
 */
final class TransactionalEmailService extends AbstractService
{
    /**
     * Retrieves one or all transactional email templates.
     * GET /transactionalEmail         — list all
     * GET /transactionalEmail/{id}    — get single template
     *
     * @param string|null $id  Leave null to list all templates
     * @return array<string,mixed>|null
     */
    public function get(?string $id = null): ?array
    {
        $endpoint = $id !== null
            ? '/transactionalEmail/' . rawurlencode($id)
            : '/transactionalEmail';

        return $this->call('GET', $endpoint);
    }

    /**
     * Creates a new transactional email template.
     * POST /transactionalEmail
     *
     * @param array<string,mixed> $payload  See class docblock for accepted keys
     * @return array<string,mixed>|null
     */
    public function create(array $payload): ?array
    {
        return $this->call('POST', '/transactionalEmail', [], $payload);
    }

    /**
     * Replaces an existing transactional email template (full update).
     * PUT /transactionalEmail/{id}
     *
     * @param array<string,mixed> $payload  See class docblock for accepted keys
     * @return array<string,mixed>|null
     */
    public function update(string $id, array $payload): ?array
    {
        return $this->call('PUT', '/transactionalEmail/' . rawurlencode($id), [], $payload);
    }

    /**
     * Deletes a transactional email template.
     * DELETE /transactionalEmail/{id}
     *
     * @return array<string,mixed>|null
     */
    public function delete(string $id): ?array
    {
        return $this->call('DELETE', '/transactionalEmail/' . rawurlencode($id));
    }
}
