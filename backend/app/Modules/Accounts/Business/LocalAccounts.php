<?php

namespace App\Modules\Accounts\Business;

use App\Models\StaffAssignment;
use Illuminate\Http\Request;

class LocalAccounts
{
    public const ACTORS = [
        'network_administrator' => 'Network Administrator', 'bank_hrm' => 'Bank HRM',
        'bank_administrator' => 'Bank Administrator', 'receptionist' => 'Receptionist',
        'donor_screener' => 'Donor Screener', 'collection_staff' => 'Collection Staff',
        'processing_technician' => 'Processing Technician', 'laboratory_technician' => 'Laboratory Technician',
        'inventory_staff' => 'Inventory Staff', 'hospital_staff' => 'Hospital Staff',
    ];

    public const BANK = 'LOCAL-DEMO-BANK';

    public const HOSPITAL = 'LOCAL-DEMO-HOSPITAL';

    public static function enabled(): bool
    {
        return app()->environment('local') && config('local_accounts.enabled');
    }

    public static function available(Request $request): bool
    {
        return self::enabled()
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }

    public static function email(string $actor): string
    {
        return 'local-demo.'.$actor.'@example.invalid';
    }

    public static function actorForEmail(string $email): ?string
    {
        foreach (array_keys(self::ACTORS) as $actor) {
            if (self::email($actor) === strtolower($email)) {
                return $actor;
            }
        }

        return null;
    }

    public static function scope(string $actor): string
    {
        return match ($actor) {
            'network_administrator' => 'system',
            'hospital_staff' => 'hospital',
            default => 'bank',
        };
    }

    public static function matches(string $actor, StaffAssignment $assignment): bool
    {
        return $assignment->role?->code === $actor && $assignment->scope === self::scope($actor)
            && match ($assignment->scope) {
                'bank' => $assignment->bloodBank?->public_id === self::BANK,
                'hospital' => $assignment->hospital?->public_id === self::HOSPITAL,
                'system' => true,
            };
    }
}
