<?php

namespace App\Modules\Inventory\Presentation;

use App\Models\BloodComponent;
use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Inventory\DataAccess\ComponentQueries;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class ExpiryNoticeController
{
    public function index(Request $request, ComponentQueries $components)
    {
        $actor = app(AccessPolicy::class)->context($request, 'inventory.expiry.view');
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'kind' => ['sometimes', 'in:expired,rejected']]);
        $page = $components->expiryNotices($actor->blood_bank_id, $data['kind'] ?? 'expired', $data['page'] ?? 1);

        $page->setCollection($page->getCollection()->map(fn (BloodComponent $component) => [
            ...$component->only(['id', 'component_reference', 'component_type', 'expires_at']),
            'blood_bank' => $actor->bloodBank->only(['public_id', 'display_name']),
        ]));

        return ApiResponse::page($page);
    }
}
