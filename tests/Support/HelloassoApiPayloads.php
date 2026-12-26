<?php

namespace App\Tests\Support;

/**
 * Payments as the HelloAsso API answers them, decoded the way the client does
 * (json_decode without the associative flag: nested stdClass).
 *
 * @internal
 */
trait HelloassoApiPayloads
{
    /**
     * @param int $cents the API gives amounts in cents
     */
    protected static function apiPayment(
        int $id = 4242,
        int $cents = 3500,
        string $email = 'payer@example.org',
        string $date = '2026-03-01T10:00:00+00:00',
        string $formSlug = 'adhesion',
        string $state = 'Authorized'
    ): \stdClass {
        return json_decode(json_encode([
            'id' => $id,
            'date' => $date,
            'amount' => $cents,
            'state' => $state,
            'order' => ['id' => 777, 'formType' => 'Membership', 'formSlug' => $formSlug],
            'payer' => ['firstName' => 'Paula', 'lastName' => 'Payer', 'email' => $email],
        ]));
    }
}
