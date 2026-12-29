<?php

namespace App\Modules\Analytics\Business;

use App\Models\BloodBank;
use App\Modules\Accounts\Business\LocalAccounts;

class ForecastCoverage
{
    public const DEMO = 'synthetic-demo-requests-v1';

    public const ATTESTED = 'attested-local-v1';

    public static function isDemo(BloodBank $bank): bool
    {
        return LocalAccounts::enabled() && $bank->public_id === LocalAccounts::BANK;
    }

    public static function attested(BloodBank $bank, string $from, string $through): bool
    {
        $start = config('services.forecast.complete_from');
        $end = config('services.forecast.complete_through');

        return config('services.forecast.complete_bank') === $bank->public_id
            && self::isDate($start) && self::isDate($end) && $start <= $from && $end >= $through;
    }

    private static function isDate(mixed $value): bool
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)) {
            return false;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
