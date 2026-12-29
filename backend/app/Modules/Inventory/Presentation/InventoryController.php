<?php

namespace App\Modules\Inventory\Presentation;

use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Inventory\DataAccess\ComponentQueries;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class InventoryController
{
    public function index(Request $request, ComponentQueries $components)
    {
        $actor = app(AccessPolicy::class)->context($request, 'inventory.view');
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'component_type' => ['sometimes', 'in:packed_red_cells,platelets,fresh_frozen_plasma'],
            'abo_group' => ['sometimes', 'in:A,B,AB,O'],
            'rh_factor' => ['sometimes', 'in:+,-'],
            'availability' => ['sometimes', 'in:available,unavailable'],
            'reference' => ['sometimes', 'string', 'max:255'],
        ]);

        return ApiResponse::page($components->inventory($actor->blood_bank_id, $filters));
    }
}
