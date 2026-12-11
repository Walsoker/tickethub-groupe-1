<?php

namespace App\Support;

/**
 * Montant au format du contrat v2 : { amount, currency }.
 *
 * `amount` est un entier exprimé dans la plus petite unité de la devise
 * (norme ISO 4217) : le centime pour l'euro, le franc pour le XOF, qui
 * n'a pas de sous-unité.
 */
final class Money
{
    /** Devise de la plateforme (toutes les catégories de billets sont en XOF). */
    public const DEFAULT_CURRENCY = 'XOF';

    /**
     * Nombre de décimales de la sous-unité, par devise (ISO 4217).
     *
     * @var array<string, int>
     */
    private const MINOR_UNITS = [
        'XOF' => 0,
        'XAF' => 0,
        'EUR' => 2,
        'USD' => 2,
    ];

    /**
     * @return array{amount: int, currency: string}
     */
    public static function format(int|float|string $price, ?string $currency = null): array
    {
        $currency = strtoupper($currency ?? self::DEFAULT_CURRENCY);
        $exponent = self::MINOR_UNITS[$currency] ?? 2;

        return [
            'amount' => (int) round((float) $price * (10 ** $exponent)),
            'currency' => $currency,
        ];
    }
}
