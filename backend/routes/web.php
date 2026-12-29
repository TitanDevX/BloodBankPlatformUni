<?php

use App\Modules\Accounts\Presentation\LocalAccountController;
use App\Modules\Accounts\Presentation\SessionController;
use App\Modules\Accounts\Presentation\StaffController;
use App\Modules\Analytics\Presentation\GenerateForecastController;
use App\Modules\Analytics\Presentation\SavedForecastController;
use App\Modules\Donations\Presentation\AssessmentController;
use App\Modules\Donations\Presentation\AttemptController;
use App\Modules\Donations\Presentation\CollectionController;
use App\Modules\Donations\Presentation\LaboratoryController;
use App\Modules\Donations\Presentation\ProcessingController;
use App\Modules\Donors\Presentation\DonorController;
use App\Modules\Inventory\Presentation\DisposalController;
use App\Modules\Inventory\Presentation\ExpiryNoticeController;
use App\Modules\Inventory\Presentation\InventoryController;
use App\Modules\Organizations\Presentation\OrganizationController;
use App\Modules\Requests\Presentation\RequestController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Laravel web middleware establishes the encrypted/HttpOnly session and XSRF
// cookie. Future browser mutations retain CSRF checks.
Route::get('/api/v1/csrf-cookie', function (Request $request) {
    $request->session()->regenerateToken();

    return response()->noContent();
});

Route::prefix('api/v1')->group(function () {
    Route::get('/session', [SessionController::class, 'show']);
    Route::post('/login', [SessionController::class, 'login']);
    Route::post('/logout', [SessionController::class, 'logout']);
    Route::post('/context', [SessionController::class, 'context']);
});

Route::prefix('api/v1')->group(function () {
    foreach (['blood-banks', 'hospitals'] as $kind) {
        Route::get('/'.$kind, [OrganizationController::class, 'index'])->defaults('kind', $kind);
        Route::post('/'.$kind, [OrganizationController::class, 'store'])->defaults('kind', $kind);
    }
    Route::get('/roles', [StaffController::class, 'roles']);
    Route::get('/staff', [StaffController::class, 'index']);
    Route::post('/staff', [StaffController::class, 'store']);
    Route::patch('/staff/{id}', [StaffController::class, 'update'])->whereNumber('id');
    Route::delete('/assignments/{id}', [StaffController::class, 'remove'])->whereNumber('id');
    Route::get('/donors', [DonorController::class, 'index']);
    Route::post('/donors', [DonorController::class, 'store']);
    Route::get('/donors/{id}', [DonorController::class, 'show'])->whereNumber('id');
    Route::patch('/donors/{id}', [DonorController::class, 'update'])->whereNumber('id');
    Route::post('/donors/{id}/attempts', [AttemptController::class, 'store'])->whereNumber('id');
    Route::get('/attempts', [AttemptController::class, 'index']);
    Route::get('/attempts/reference/{reference}', [AttemptController::class, 'reference']);
    Route::get('/attempts/{id}', [AttemptController::class, 'show'])->whereNumber('id');
    Route::get('/attempts/{id}/ticket', [AttemptController::class, 'ticket'])->whereNumber('id');
    Route::get('/attempts/{id}/collection/labels', [CollectionController::class, 'labels'])->whereNumber('id');
    Route::post('/attempts/{id}/assessment', [AssessmentController::class, 'store'])->whereNumber('id');
    Route::post('/attempts/{id}/collection/start', [CollectionController::class, 'start'])->whereNumber('id');
    Route::post('/attempts/{id}/collection/finish', [CollectionController::class, 'finish'])->whereNumber('id');
    Route::post('/attempts/{id}/processing', [ProcessingController::class, 'save'])->whereNumber('id');
    Route::post('/attempts/{id}/laboratory/results', [LaboratoryController::class, 'record'])->whereNumber('id');
    Route::post('/attempts/{id}/laboratory/finalize', [LaboratoryController::class, 'finalize'])->whereNumber('id');
    Route::post('/inventory/components/{id}/disposal', [DisposalController::class, 'store'])->whereNumber('id');
    Route::post('/forecasts', [GenerateForecastController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/forecasts/runs/{id}', [GenerateForecastController::class, 'status'])->whereNumber('id');
    Route::get('/forecasts', [SavedForecastController::class, 'index']);
    Route::get('/forecasts/history', [SavedForecastController::class, 'history']);
    Route::get('/forecasts/{id}', [SavedForecastController::class, 'show'])->whereNumber('id');
    Route::get('/inventory/components', [InventoryController::class, 'index']);
    Route::get('/inventory/expiry-notices', [ExpiryNoticeController::class, 'index']);
    Route::post('/request-matches', [RequestController::class, 'match']);
    Route::get('/requests', [RequestController::class, 'index']);
    Route::post('/requests', [RequestController::class, 'store']);
    Route::post('/requests/{id}/accept', [RequestController::class, 'accept'])->whereNumber('id');
    Route::post('/requests/{id}/reject', [RequestController::class, 'reject'])->whereNumber('id');
});

// Explicitly enabled loopback-only demo account picker; normal CSRF still applies.
Route::get('/api/v1/local-accounts', [LocalAccountController::class, 'index']);
Route::post('/api/v1/local-accounts/{actor}', [LocalAccountController::class, 'login'])->middleware('throttle:30,1');
