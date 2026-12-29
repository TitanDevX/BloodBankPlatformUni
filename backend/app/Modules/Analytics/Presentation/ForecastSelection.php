<?php

namespace App\Modules\Analytics\Presentation;

class ForecastSelection
{
    public const RULES = [
        'component_type' => ['required', 'in:packed_red_cells,platelets,fresh_frozen_plasma'],
        'abo_group' => ['required', 'in:A,B,AB,O'],
        'rh_factor' => ['required', 'in:+,-'],
        'horizon_days' => ['required', 'integer', 'in:7,30'],
    ];
}
