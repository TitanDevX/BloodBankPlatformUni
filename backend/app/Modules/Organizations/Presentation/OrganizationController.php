<?php

namespace App\Modules\Organizations\Presentation;

use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Organizations\DataAccess\OrganizationStore;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OrganizationController
{
    public function index(Request $request, string $kind, OrganizationStore $organizations)
    {
        app(AccessPolicy::class)->context($request, 'organizations.manage');
        $page = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);

        return ApiResponse::page($organizations->list($kind, $page['per_page'] ?? 25));
    }

    public function store(Request $request, string $kind, OrganizationStore $organizations)
    {
        app(AccessPolicy::class)->context($request, 'organizations.manage');
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:255'], 'address' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'], 'longitude' => ['required', 'numeric', 'between:-180,180'],
            'contact_phone' => ['nullable', 'string', 'max:255'], 'contact_email' => ['nullable', 'email', 'max:255'],
        ]);
        $data['public_id'] = (string) Str::uuid();
        $data['active'] = true;

        return response()->json(['data' => $organizations->create($kind, $data)], 201);
    }
}
