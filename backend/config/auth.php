<?php

use App\Models\StaffAccount;

return [
    'defaults' => ['guard' => 'web', 'passwords' => 'staff'],
    'guards' => ['web' => ['driver' => 'session', 'provider' => 'staff']],
    'providers' => ['staff' => ['driver' => 'eloquent', 'model' => StaffAccount::class]],
    // No password-reset endpoint is exposed in this phase.
    'passwords' => [],
    'password_timeout' => 10800,
];
