<?php

use App\Http\Controllers\Api\SimaksiController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

Route::get('/login', fn() => response()->json(['message' => 'Unauthenticated.'], 401))->name('login');

Route::post('/auth/login', [SimaksiController::class, 'login']);
Route::post('/auth/register', [SimaksiController::class, 'register']);

Route::get('/mountains', [SimaksiController::class, 'mountains']);
Route::get('/mountains/{id}', [SimaksiController::class, 'mountainShow']);
Route::get('/trails', [SimaksiController::class, 'trails']);
Route::get('/trails/{id}', [SimaksiController::class, 'trailShow']);
Route::get('/trail-points', [SimaksiController::class, 'trailPoints']);
Route::get('/trail-conditions', [SimaksiController::class, 'trailConditions']);
Route::get('/trail-segments', fn() => app(SimaksiController::class)->simpleList('trail_segments'));
Route::get('/quota', [SimaksiController::class, 'quota']);
Route::get('/quota-overrides', [SimaksiController::class, 'quotaOverrides']);
Route::get('/tariff-rules', [SimaksiController::class, 'tariffRules']);
Route::get('/tariff-components', [SimaksiController::class, 'tariffComponents']);
Route::post('/tariffs/calculate', [SimaksiController::class, 'calculateTariff']);

Route::get('/announcements', fn() => app(SimaksiController::class)->simpleList('announcements'));
Route::get('/reviews', fn() => app(SimaksiController::class)->simpleList('reviews'));
Route::get('/trail-closures', fn() => app(SimaksiController::class)->simpleList('trail_closures'));
Route::get('/guides', fn() => app(SimaksiController::class)->simpleList('guides'));
Route::get('/notifications', fn() => app(SimaksiController::class)->simpleList('notifications'));
Route::get('/health-declarations', fn() => app(SimaksiController::class)->simpleList('health_declarations'));
Route::get('/health-declarations/queue', fn() => app(SimaksiController::class)->simpleList('health_declarations'));

Route::get('/settings', function () {
    $defaults = [
        'booking_window_days' => 60,
        'payment_expiry_minutes' => 60,
        'min_group_size' => 2,
        'max_group_size' => 10,
        'max_duration_days' => 14,
        'default_guide_ratio' => 5,
        'health_doc_validity_days' => 7,
        'ecotrack_mandatory' => true,
        'allow_user_reschedule' => true,
        'reschedule_cutoff_days' => 2,
    ];
    if (!Schema::hasTable('system_settings')) {
        return response()->json($defaults);
    }
    $row = DB::table('system_settings')->first();
    return response()->json($row ? array_merge($defaults, (array) $row) :$defaults);
});

Route::get('/bookings/share/{code}', function ($code) {$query = DB::table('bookings');
    if (Schema::hasColumn('bookings', 'booking_code')) {
        $query->where('booking_code',$code);
    } elseif (Schema::hasColumn('bookings', 'code')) {
        $query->where('code',$code);
    }
    $booking =$query->first();

    if (!$booking) {
        return response()->json(['message' => 'Booking not found'], 404);
    }

    return response()->json(['data' => $booking]);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [SimaksiController::class, 'me']);

    // Bookings & Pembayaran
    Route::get('/bookings', [SimaksiController::class, 'bookings']);
    Route::post('/bookings', [SimaksiController::class, 'bookingStore']);
    Route::get('/bookings/{id}', [SimaksiController::class, 'bookingShow']);
    Route::match(['put', 'patch'], '/bookings/{id}', [SimaksiController::class, 'bookingUpdate']);
    Route::delete('/bookings/{id}', [SimaksiController::class, 'bookingDestroy']);
    Route::post('/bookings/{id}/pay', [SimaksiController::class, 'payBooking']);
    Route::post('/bookings/{id}/cancel', [SimaksiController::class, 'cancelBooking']);

    // Refunds
    Route::get('/refunds', [SimaksiController::class, 'refunds']);
    Route::post('/refunds', [SimaksiController::class, 'refundStore']);
    Route::match(['put', 'patch'], '/refunds/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('refunds', $id,$r));
    Route::delete('/refunds/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('refunds',$id));

    // Check-in & Check-out
    Route::get('/checkins', [SimaksiController::class, 'checkins']);
    Route::post('/checkins', [SimaksiController::class, 'doCheckin']);
    Route::post('/checkins/checkin', [SimaksiController::class, 'doCheckin']);
    Route::post('/checkins/checkout', [SimaksiController::class, 'doCheckout']);
    Route::match(['put', 'patch'], '/checkins/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('checkins', $id,$r));
    Route::delete('/checkins/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('checkins',$id));

    // Laporan & Ekspor CSV
    Route::get('/reports/summary', [SimaksiController::class, 'reportSummary']);
    Route::get('/reports/export', [SimaksiController::class, 'reportExport']);
    Route::get('/reports/export.csv', [SimaksiController::class, 'reportExport']);

    // Health Declarations
    Route::post('/health-declarations', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('health_declarations',$r));
    Route::match(['put', 'patch'], '/health-declarations/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('health_declarations', $id,$r));
    Route::match(['put', 'patch'], '/health-declarations/{id}/review', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('health_declarations', $id,$r));
    Route::delete('/health-declarations/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('health_declarations',$id));

    // CRUD Gunung, Jalur, Peta & Pos, Kondisi Jalur, Tutup Jalur
    Route::post('/mountains', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('mountains',$r));
    Route::match(['put', 'patch'], '/mountains/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('mountains', $id,$r));
    Route::delete('/mountains/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('mountains',$id));

    Route::post('/trails', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('trails',$r));
    Route::match(['put', 'patch'], '/trails/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('trails', $id,$r));
    Route::delete('/trails/{id}', [SimaksiController::class, 'trailDestroy']);

    Route::post('/trail-points', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('trail_points',$r));
    Route::match(['put', 'patch'], '/trail-points/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('trail_points', $id,$r));
    Route::delete('/trail-points/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('trail_points',$id));

    Route::post('/trail-conditions', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('trail_conditions',$r));
    Route::match(['put', 'patch'], '/trail-conditions/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('trail_conditions', $id,$r));
    Route::delete('/trail-conditions/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('trail_conditions',$id));

    Route::post('/trail-closures', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('trail_closures',$r));
    Route::match(['put', 'patch'], '/trail-closures/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('trail_closures', $id,$r));
    Route::delete('/trail-closures/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('trail_closures',$id));

    // CRUD Kuota Harian & Quota Overrides (Tambah, Edit tanpa ID / dengan ID, dan Hapus)
    Route::post('/quota', [SimaksiController::class, 'quotaOverrideStore']);
    Route::match(['put', 'patch'], '/quota', [SimaksiController::class, 'quotaOverrideUpsert']);
    Route::match(['put', 'patch'], '/quota/{id}', [SimaksiController::class, 'quotaOverrideUpdate']);
    Route::delete('/quota/{id}', [SimaksiController::class, 'quotaOverrideDestroy']);

    Route::post('/quota-overrides', [SimaksiController::class, 'quotaOverrideStore']);
    Route::match(['put', 'patch'], '/quota-overrides', [SimaksiController::class, 'quotaOverrideUpsert']);
    Route::match(['put', 'patch'], '/quota-overrides/{id}', [SimaksiController::class, 'quotaOverrideUpdate']);
    Route::delete('/quota-overrides/{id}', [SimaksiController::class, 'quotaOverrideDestroy']);

    // CRUD Tarif & Biaya
    Route::post('/tariff-rules', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('tariff_rules',$r));
    Route::match(['put', 'patch'], '/tariff-rules/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('tariff_rules', $id,$r));
    Route::delete('/tariff-rules/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('tariff_rules',$id));

    Route::post('/tariff-components', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('tariff_components',$r));
    Route::match(['put', 'patch'], '/tariff-components/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('tariff_components', $id,$r));
    Route::delete('/tariff-components/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('tariff_components',$id));

    // CRUD Pengumuman, Pemandu, Insiden, Blacklist, Pengaturan, Users
    Route::post('/announcements', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('announcements',$r));
    Route::match(['put', 'patch'], '/announcements/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('announcements', $id,$r));
    Route::delete('/announcements/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('announcements',$id));

    Route::post('/guides', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('guides',$r));
    Route::match(['put', 'patch'], '/guides/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('guides', $id,$r));
    Route::delete('/guides/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('guides',$id));

    Route::get('/incidents', fn() => app(SimaksiController::class)->simpleList('incidents'));
    Route::post('/incidents', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('incidents',$r));
    Route::match(['put', 'patch'], '/incidents/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('incidents', $id,$r));
    Route::delete('/incidents/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('incidents',$id));

    Route::get('/blacklist', fn() => app(SimaksiController::class)->simpleList('blacklist'));
    Route::post('/blacklist', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('blacklist',$r));
    Route::match(['put', 'patch'], '/blacklist/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('blacklist', $id,$r));
    Route::delete('/blacklist/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('blacklist',$id));

    Route::get('/ecotrack', fn() => app(SimaksiController::class)->simpleList('trash_declarations'));
    Route::post('/ecotrack', fn(\Illuminate\Http\Request $r) => app(SimaksiController::class)->genericStore('trash_declarations',$r));

    Route::get('/audit-logs', fn() => app(SimaksiController::class)->simpleList('audit_logs'));
    Route::get('/users', fn() => \App\Models\User::all());
    Route::match(['put', 'patch'], '/users/{id}', fn(\Illuminate\Http\Request $r,$id) => app(SimaksiController::class)->genericUpdate('users', $id,$r));
    Route::delete('/users/{id}', fn($id) => app(SimaksiController::class)->genericDestroy('users',$id));

    Route::match(['post', 'put', 'patch'], '/settings', [SimaksiController::class, 'saveSettings']);
});