<?php

// Read-only schema summary; no donor/patient fields or credential values.
require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection();
$tables = $db->select('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME');
foreach ($tables as $table) {
    $name = $table->TABLE_NAME;
    $count = $db->table($name)->count();
    echo $name, ': ', $count, " rows\n";
}
