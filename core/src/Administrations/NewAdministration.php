<?php

declare(strict_types=1);

namespace Openbalans\Core\Administrations;

use InvalidArgumentException;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Models\Administration;

/**
 * What every way to create an administration shares. The ledger is set up by an action of its own, inside the new
 * administration, because platform does not know the ledger (ADR-0001).
 */
final readonly class NewAdministration
{
    public function create(string $name, string $currency, Changes $changes): Administration
    {
        $administration = Administration::query()->create(['name' => $name, 'base_currency' => $this->currency($currency)]);
        $changes->of('administration', $administration->id)->changed('base_currency', null, $administration->base_currency);

        return $administration;
    }

    private function currency(string $code): string
    {
        try {
            $currency = Currency::of($code)->code;
        } catch (InvalidArgumentException) {
            throw new Refused(Refused::INVALID_INPUT, ['currency' => 'invalid']);
        }

        // The ledger takes no other base currency (ADR-0008), so the administration could never be used.
        if ($currency !== 'EUR') {
            throw new Refused(Refused::INVALID_INPUT, ['currency' => 'not_supported']);
        }

        return $currency;
    }
}
