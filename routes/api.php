<?php

use App\Http\Controllers\Api\AdminResourceController;
use App\Http\Controllers\Api\GuideController;
use App\Http\Controllers\Api\HealthDeclarationController;
use App\Http\Controllers\Api\SimaksiController;
use App\Http\Controllers\Api\TrailConditionController;
use Illuminate\Support\Facades\Route;

// Fallback supaya request tanpa token mengembalikan JSON 401, bukan error Route [login]
Route::get('/login', fn() => response()->json(['message' => 'Unauthenticated.'], 401))->name('login');

// Public endpoints
Route::post('/auth/login', [SimaksiController::class, 'login']);
Route::post('/auth/register', [SimaksiController::class, 'register']);
Route::get('/mountains', [SimaksiController::class, 'mountains']);
Route::get('/mountains/{id}', [SimaksiController::class, 'mountainShow']);
Route::get('/trails', [SimaksiController::class, 'trails']);
Route::get('/trails/{id}', [SimaksiController::class, 'trailShow']);
Route::get('/trail-points', [SimaksiController::class, 'trailPoints']);
Route::get('/trail-segments', [SimaksiController::class, 'trailSegments']);
Route::get('/quota', [SimaksiController::class, 'quota']);
Route::get('/tariff-rules', [SimaksiController::class, 'tariffRules']);
Route::get('/tariff-components', [SimaksiController::class, 'tariffComponents']);
Route::post('/tariffs/calculate', [SimaksiController::class, 'calculateTariff']);
Route::get('/announcements', fn() => app(SimaksiController::class)->simpleList('announcements'));
Route::get('/reviews', fn() => app(SimaksiController::class)->simpleList('reviews'));
Route::get('/trail-conditions', [TrailConditionController::class, 'index']);
Route::get('/trail-conditions/{id}', [TrailConditionController::class, 'show'])->whereNumber('id');
Route::get('/trail-closures', fn() => app(SimaksiController::class)->simpleList('trail_closures'));
Route::get('/guides', fn() => app(SimaksiController::class)->simpleList('guides'));
Route::get('/notifications', fn() => app(SimaksiController::class)->simpleList('notifications'));
Route::get('/settings', fn() => response()->json(\Illuminate\Support\Facades\DB::table('system_settings')->first() ?? [
    'booking_window_days' => 60, 'payment_expiry_minutes' => 60, 'min_group_size' => 2,
    'max_group_size' => 10, 'max_duration_days' => 14, 'default_guide_ratio' => 5,
    'health_doc_validity_days' => 7, 'ecotrack_mandatory' => true,
    'allow_user_reschedule' => true, 'reschedule_cutoff_days' => 2,
]));

// Protected endpoints (butuh Bearer Token)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [SimaksiController::class, 'me']);
    Route::get('/bookings', [SimaksiController::class, 'bookings']);
    Route::post('/bookings', [SimaksiController::class, 'bookingStore']);
    Route::get('/bookings/{id}', [SimaksiController::class, 'bookingShow']);
    Route::post('/bookings/{id}/pay', [SimaksiController::class, 'payBooking']);
    Route::post('/bookings/{id}/cancel', [SimaksiController::class, 'cancelBooking']);

    Route::get('/checkins', [SimaksiController::class, 'checkins']);
    Route::post('/checkins/checkin', [SimaksiController::class, 'doCheckin']);
    Route::post('/checkins/checkout', [SimaksiController::class, 'doCheckout']);

    Route::get('/incidents', fn() => app(SimaksiController::class)->simpleList('incidents'));
    Route::get('/blacklist', fn() => app(SimaksiController::class)->simpleList('blacklist'));
    Route::get('/ecotrack', fn() => app(SimaksiController::class)->simpleList('trash_declarations'));
    Route::get('/audit-logs', fn() => app(SimaksiController::class)->simpleList('audit_logs'));
    Route::get('/reports/summary', [SimaksiController::class, 'reportSummary']);
    Route::get('/reports/export', [SimaksiController::class, 'reportExport']);
    Route::get('/reports/export.csv', [SimaksiController::class, 'reportExport']);
    Route::post('/guides', [GuideController::class, 'store']);
    Route::match(['put', 'patch'], '/guides/{id}', [GuideController::class, 'update'])->whereNumber('id');
    Route::delete('/guides/{id}', [GuideController::class, 'destroy'])->whereNumber('id');
    // Deklarasi kesehatan
    Route::get('/health-declarations/queue', [HealthDeclarationController::class, 'queue']);
    Route::post('/health-declarations', [HealthDeclarationController::class, 'store']);
    Route::match(['put', 'patch'], '/health-declarations/{id}/review', [HealthDeclarationController::class, 'review'])->whereNumber('id');

    // CRUD admin/officer untuk data master (GET tetap lewat endpoint yang sudah ada)
    $adminResources = 'mountains|trails|tariff-rules|tariff-components|announcements|trail-closures|trail-conditions|blacklist|incidents';
    Route::post('/{resource}', [AdminResourceController::class, 'store'])->where('resource', $adminResources);
    Route::match(['put', 'patch'], '/{resource}/{id}', [AdminResourceController::class, 'update'])
        ->where(['resource' => $adminResources, 'id' => '[0-9]+']);
    Route::delete('/{resource}/{id}', [AdminResourceController::class, 'destroy'])
        ->where(['resource' => $adminResources, 'id' => '[0-9]+']);

    Route::get('/users', fn() => \App\Models\User::all());
});