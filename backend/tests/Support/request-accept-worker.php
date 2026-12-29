<?php

use App\Modules\Requests\Business\RequestWorkflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $requestId, $staffId, $assignmentId, $readyFile, $gateFile] = $argv;
$session = app('session')->driver();
$session->start();
$session->put('active_assignment_id', (int) $assignmentId);
$request = Request::create('/api/v1/requests/'.$requestId.'/accept', 'POST');
$request->setLaravelSession($session);
Auth::loginUsingId((int) $staffId);
file_put_contents($readyFile, 'ready');
while (! file_exists($gateFile)) {
    usleep(10000);
}
file_put_contents($readyFile.'.trying', 'trying');

try {
    $result = app(RequestWorkflow::class)->accept($request, (int) $requestId);
    fwrite(STDOUT, json_encode(['status' => $result['request']->status, 'allocations' => count($result['allocated'])], JSON_THROW_ON_ERROR));
} catch (ConflictHttpException $exception) {
    fwrite(STDOUT, json_encode(['status' => 'conflict', 'allocations' => 0], JSON_THROW_ON_ERROR));
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage());
    exit(1);
}
