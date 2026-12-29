<?php

namespace App\Modules\Donations\Business;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ComponentExpiry
{
    private const PROFILES = [
        'packed_red_cells' => ['red_cells_35d' => 35, 'red_cells_sagm_42d' => 42],
        'platelets' => ['platelets_5d' => 5],
        'fresh_frozen_plasma' => ['fresh_frozen_plasma_1y' => 365],
    ];

    public function expiry(string $type, string $profile, CarbonImmutable $collectionTime): CarbonImmutable
    {
        if (! isset(self::PROFILES[$type][$profile])) {
            throw ValidationException::withMessages(['components' => 'Choose a valid expiry profile for the component type.']);
        }

        $collectionDay = $collectionTime->utc()->startOfDay();
        if ($profile === 'fresh_frozen_plasma_1y') {
            return $collectionDay->addYear()->endOfDay();
        }

        return $collectionDay->addDays(self::PROFILES[$type][$profile])->endOfDay();
    }

    public function profiles(): array
    {
        return self::PROFILES;
    }
}
