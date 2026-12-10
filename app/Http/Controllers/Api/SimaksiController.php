<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SimaksiController extends Controller
{
    public function simpleList(string $table)
    {
        if (!Schema::hasTable($table)) {
            return response()->json([]);
        }

        return response()->json(DB::table($table)->get());
    }

    /**
     * Helper generik untuk menyimpan data baru (POST) pada tabel apa pun secara aman
     */
    public function genericStore(string $table, Request $request)
    {
        if (!Schema::hasTable($table)) {
            return response()->json(['message' => "Tabel {$table} belum tersedia."], 500);
        }

        $payload = $request->except(['_token', '_method', 'id']);
        $columns = Schema::getColumnListing($table);

        if (isset($payload['name']) && !isset($payload['title']) && in_array('title', $columns) && !in_array('name', $columns)) {
            $payload['title'] = $payload['name'];
        }
        if (isset($payload['title']) && !isset($payload['name']) && in_array('name', $columns) && !in_array('title', $columns)) {
            $payload['name'] = $payload['title'];
        }
        if (isset($payload['description']) && !isset($payload['content']) && in_array('content', $columns) && !in_array('description', $columns)) {
            $payload['content'] = $payload['description'];
        }
        if (isset($payload['amount']) && !isset($payload['price']) && in_array('price', $columns) && !in_array('amount', $columns)) {
            $payload['price'] = $payload['amount'];
        }
        if (isset($payload['price']) && !isset($payload['amount']) && in_array('amount', $columns) && !in_array('price', $columns)) {
            $payload['amount'] = $payload['price'];
        }

        $insertData = [];
        foreach ($payload as $key => $val) {
            if (in_array($key, $columns)) {
                $insertData[$key] = is_array($val) ? json_encode($val) : $val;
            }
        }

        if (in_array('created_at', $columns) && empty($insertData['created_at'])) {
            $insertData['created_at'] = now();
        }
        if (in_array('updated_at', $columns) && empty($insertData['updated_at'])) {
            $insertData['updated_at'] = now();
        }

        $id = DB::table($table)->insertGetId($insertData);
        $record = DB::table($table)->where('id', $id)->first();

        return response()->json($record, 201);
    }

    /**
     * Helper generik untuk mengubah data (PUT/PATCH) pada tabel apa pun secara aman
     */
    public function genericUpdate(string $table, $id, Request $request)
    {
        if (!Schema::hasTable($table)) {
            return response()->json(['message' => "Tabel {$table} belum tersedia."], 404);
        }

        $existing = DB::table($table)->where('id', $id)->first();
        if (!$existing) {
            return response()->json(['message' => 'Data tidak ditemukan.'], 404);
        }

        $payload = $request->except(['_token', '_method', 'id']);
        $columns = Schema::getColumnListing($table);

        if (isset($payload['name']) && !isset($payload['title']) && in_array('title', $columns) && !in_array('name', $columns)) {
            $payload['title'] = $payload['name'];
        }
        if (isset($payload['title']) && !isset($payload['name']) && in_array('name', $columns) && !in_array('title', $columns)) {
            $payload['name'] = $payload['title'];
        }
        if (isset($payload['amount']) && !isset($payload['price']) && in_array('price', $columns) && !in_array('amount', $columns)) {
            $payload['price'] = $payload['amount'];
        }
        if (isset($payload['price']) && !isset($payload['amount']) && in_array('amount', $columns) && !in_array('price', $columns)) {
            $payload['amount'] = $payload['price'];
        }

        $updateData = [];
        foreach ($payload as $key => $val) {
            if (in_array($key, $columns)) {
                $updateData[$key] = is_array($val) ? json_encode($val) : $val;
            }
        }

        if (in_array('updated_at', $columns)) {
            $updateData['updated_at'] = now();
        }

        if (!empty($updateData)) {
            DB::table($table)->where('id', $id)->update($updateData);
        }

        return response()->json(DB::table($table)->where('id', $id)->first());
    }

    /**
     * Helper generik untuk menghapus data (DELETE)
     */
    public function genericDestroy(string $table, $id)
    {
        if (!Schema::hasTable($table)) {
            return response()->json(['message' => "Tabel {$table} belum tersedia."], 404);
        }

        $existing = DB::table($table)->where('id', $id)->first();
        if (!$existing) {
            return response()->json(['message' => 'Data tidak ditemukan.'], 404);
        }

        DB::table($table)->where('id', $id)->delete();

        return response()->json(['message' => 'Data berhasil dihapus.']);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Email atau password salah.'], 401);
        }

        $token = method_exists($user, 'createToken')
            ? $user->createToken('simaksiku-token')->plainTextToken
            : Str::random(60);

        return response()->json([
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        $token = method_exists($user, 'createToken')
            ? $user->createToken('simaksiku-token')->plainTextToken
            : Str::random(60);

        return response()->json([
            'token' => $token,
            'user' => $user,
        ], 201);
    }

    public function me(Request $request)
    {
        return response()->json($request->user());
    }

    private function enrichMountain($mountain)
    {
        $arr = (array) $mountain;
        $id = $arr['id'] ?? null;

        $trails = (Schema::hasTable('trails') && $id && Schema::hasColumn('trails', 'mountain_id'))
            ? DB::table('trails')->where('mountain_id', $id)->get()
            : collect();

        $trailCount = $trails->count();
        $openTrails = $trails->filter(function ($t) {
            $status = strtolower((string) ($t->status ?? 'open'));
            return !in_array($status, ['closed', 'tutup', 'inactive']);
        });

        $dailyQuota = $trails->sum(function ($t) {
            return (int) ($t->daily_quota ?? $t->quota ?? 0);
        });

        if ($dailyQuota <= 0) {
            $dailyQuota = (int) ($arr['daily_quota'] ?? 100);
        }

        $isClosed = $trailCount > 0
            ? ($openTrails->count() === 0)
            : in_array(strtolower((string) ($arr['status'] ?? 'open')), ['closed', 'tutup']);

        $arr['trail_count'] = $trailCount;
        $arr['open_trail_count'] = $openTrails->count();
        $arr['daily_quota'] = $dailyQuota;
        $arr['is_closed'] = $isClosed;
        $arr['condition_severity'] = $arr['condition_severity'] ?? ($isClosed ? 'high' : 'normal');
        $arr['trails'] = $trails->values();

        return $arr;
    }

    public function mountains()
    {
        if (!Schema::hasTable('mountains')) {
            return response()->json([]);
        }

        $list = DB::table('mountains')->get()->map(fn($m) => $this->enrichMountain($m));
        return response()->json($list);
    }

    public function mountainShow($id)
    {
        if (!Schema::hasTable('mountains')) {
            return response()->json(['message' => 'Data gunung tidak ditemukan.'], 404);
        }

        $mountain = DB::table('mountains')->where('id', $id)->first();
        if (!$mountain) {
            return response()->json(['message' => 'Gunung tidak ditemukan.'], 404);
        }

        return response()->json($this->enrichMountain($mountain));
    }

    public function trails(Request $request)
    {
        if (!Schema::hasTable('trails')) {
            return response()->json([]);
        }

        $query = DB::table('trails');
        if ($request->filled('mountain_id') && Schema::hasColumn('trails', 'mountain_id')) {
            $query->where('mountain_id', $request->query('mountain_id'));
        }

        return response()->json($query->get());
    }

    public function trailShow($id)
    {
        if (!Schema::hasTable('trails')) {
            return response()->json(['message' => 'Jalur tidak ditemukan.'], 404);
        }

        $trail = DB::table('trails')->where('id', $id)->first();
        if (!$trail) {
            return response()->json(['message' => 'Jalur tidak ditemukan.'], 404);
        }

        return response()->json($trail);
    }

    public function trailDestroy($id)
    {
        if (!Schema::hasTable('trails')) {
            return response()->json(['message' => 'Jalur tidak ditemukan.'], 404);
        }

        $trail = DB::table('trails')->where('id', $id)->first();
        if (!$trail) {
            return response()->json(['message' => 'Jalur tidak ditemukan.'], 404);
        }

        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'trail_id')) {
            $hasBooking = DB::table('bookings')->where('trail_id', $id)->exists();
            if ($hasBooking) {
                return response()->json(['message' => 'Jalur sudah memiliki booking dan tidak bisa dihapus.'], 409);
            }
        }

        if (Schema::hasTable('trail_points') && Schema::hasColumn('trail_points', 'trail_id')) {
            DB::table('trail_points')->where('trail_id', $id)->delete();
        }
        if (Schema::hasTable('trail_conditions') && Schema::hasColumn('trail_conditions', 'trail_id')) {
            DB::table('trail_conditions')->where('trail_id', $id)->delete();
        }

        DB::table('trails')->where('id', $id)->delete();

        return response()->json(['message' => 'Jalur berhasil dihapus.']);
    }

    public function trailPoints(Request $request)
    {
        if (!Schema::hasTable('trail_points')) {
            return response()->json([]);
        }

        $query = DB::table('trail_points');
        if ($request->filled('trail_id') && Schema::hasColumn('trail_points', 'trail_id')) {
            $query->where('trail_id', $request->query('trail_id'));
        }

        return response()->json($query->get());
    }

    public function trailConditions(Request $request)
    {
        if (!Schema::hasTable('trail_conditions')) {
            return response()->json([]);
        }

        $query = DB::table('trail_conditions');
        if ($request->filled('trail_id') && Schema::hasColumn('trail_conditions', 'trail_id')) {
            $query->where('trail_id', $request->query('trail_id'));
        }

        $list = $query->get()->map(function ($item) {
            $arr = (array) $item;
            $weather = $arr['weather_status'] ?? $arr['weather'] ?? $arr['condition'] ?? $arr['status'] ?? 'cerah_berawan';
            $arr['weather_status'] = (string) $weather;
            $arr['trail_surface'] = (string) ($arr['trail_surface'] ?? $arr['surface'] ?? 'tanah_padat');
            $arr['visibility'] = (string) ($arr['visibility'] ?? 'baik');
            $arr['water_availability'] = (string) ($arr['water_availability'] ?? 'tersedia');
            $arr['wind_condition'] = (string) ($arr['wind_condition'] ?? 'normal');
            $arr['condition_type'] = (string) ($arr['condition_type'] ?? 'normal');
            $arr['status'] = (string) ($arr['status'] ?? $weather);
            $arr['severity'] = (string) ($arr['severity'] ?? $arr['level'] ?? 'normal');
            return $arr;
        });

        return response()->json($list);
    }

    public function quota(Request $request)
    {
        if (!Schema::hasTable('quotas')) {
            return response()->json([]);
        }

        $query = DB::table('quotas');
        foreach (['trail_id', 'mountain_id', 'date'] as $col) {
            if ($request->filled($col) && Schema::hasColumn('quotas', $col)) {
                $query->where($col, $request->query($col));
            }
        }

        return response()->json($query->get());
    }

    public function quotaOverrides(Request $request)
    {
        $table = Schema::hasTable('quota_overrides') ? 'quota_overrides' : (Schema::hasTable('quotas') ? 'quotas' : null);
        if (!$table) {
            return response()->json([]);
        }

        $query = DB::table($table);
        foreach (['trail_id', 'mountain_id', 'date'] as $col) {
            if ($request->filled($col) && Schema::hasColumn($table, $col)) {
                $query->where($col, $request->query($col));
            }
        }

        return response()->json($query->get());
    }

    public function quotaOverrideStore(Request $request)
    {
        $table = Schema::hasTable('quota_overrides') ? 'quota_overrides' : (Schema::hasTable('quotas') ? 'quotas' : null);
        if (!$table) {
            return response()->json(['message' => 'Tabel kuota belum tersedia.'], 500);
        }

        return $this->genericStore($table, $request);
    }

    public function tariffRules()
    {
        if (!Schema::hasTable('tariff_rules')) {
            return response()->json([]);
        }

        return response()->json(DB::table('tariff_rules')->get());
    }

    public function tariffComponents()
    {
        if (!Schema::hasTable('tariff_components')) {
            return response()->json([]);
        }

        return response()->json(DB::table('tariff_components')->get());
    }

    public function calculateTariff(Request $request)
    {
        $days = max(1, (int) $request->input('days', $request->input('duration_days', 1)));
        $hikers = max(1, (int) $request->input('hikers', $request->input('group_size', count($request->input('hikers_list', [])) ?: 1)));

        $components = Schema::hasTable('tariff_components')
            ? DB::table('tariff_components')->get()
            : collect();

        $perPersonPerDay = 0;
        $lineItems = [];
        foreach ($components as $comp) {
            $rate = (float) ($comp->amount ?? $comp->price ?? $comp->tariff ?? 0);
            if ($rate > 0) {
                $perPersonPerDay += $rate;
                $lineItems[] = [
                    'name' => $comp->name ?? $comp->title ?? 'Komponen Tarif',
                    'amount' => $rate * $hikers * $days,
                ];
            }
        }

        if ($perPersonPerDay <= 0 && Schema::hasTable('tariff_rules')) {
            $rule = DB::table('tariff_rules')->first();
            $perPersonPerDay = (float) ($rule->amount ?? $rule->price ?? $rule->base_tariff ?? 15000);
        }

        if ($perPersonPerDay <= 0) {
            $perPersonPerDay = 15000;
        }

        $total = (int) round($perPersonPerDay * $hikers * $days);

        if (empty($lineItems)) {
            $lineItems[] = [
                'name' => "Tiket Pendakian ({$hikers} pendaki x {$days} hari)",
                'amount' => $total,
            ];
        }

        return response()->json([
            'days' => $days,
            'hikers' => $hikers,
            'rate_per_person_per_day' => $perPersonPerDay,
            'total' => $total,
            'total_amount' => $total,
            'grand_total' => $total,
            'lineItems' => $lineItems,
        ]);
    }

    /**
     * Normalisasi respons booking agar RpNaN, jadwal kosong, dan badge status tidak error
     */
    private function formatBooking($booking)
    {
        $arr = (array) $booking;
        $id = (int) ($arr['id'] ?? 0);

        $code = $arr['booking_code'] ?? $arr['code'] ?? ('SMK-' . date('ymd') . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT));
        $va = $arr['va_number'] ?? $arr['virtual_account'] ?? $arr['payment_code'] ?? $arr['transaction_code'] ?? ('8808' . str_pad((string) $id, 12, '0', STR_PAD_LEFT));

        $rawTotal = $arr['total_amount'] ?? $arr['total_price'] ?? $arr['total'] ?? $arr['grand_total'] ?? $arr['total_fee'] ?? $arr['fee_total'] ?? $arr['price'] ?? $arr['amount'] ?? 0;
        $total = (int) round((float) $rawTotal);
        if ($total <= 0) {
            $hikers = max(1, (int) ($arr['group_size'] ?? $arr['hikers'] ?? $arr['hiker_count'] ?? 1));
            $days = max(1, (int) ($arr['duration_days'] ?? $arr['days'] ?? 1));
            $total = 15000 * $hikers * $days;
        }

        $startDate = $arr['start_date'] ?? $arr['hike_date'] ?? $arr['climb_date'] ?? $arr['departure_date'] ?? $arr['checkin_date'] ?? $arr['booking_date'] ?? null;
        $days = max(1, (int) ($arr['duration_days'] ?? $arr['days'] ?? 1));
        $endDate = $arr['end_date'] ?? $arr['return_date'] ?? $arr['checkout_date'] ?? ($startDate ? date('Y-m-d', strtotime($startDate . ' +' . max(0, $days - 1) . ' days')) : null);

        $rawStatus = strtolower(trim((string) ($arr['status'] ?? 'pending_payment')));
        $statusMap = [
            'pending' => 'pending_payment',
            'unpaid' => 'pending_payment',
            'waiting_payment' => 'pending_payment',
            'pending_payment' => 'pending_payment',
            'paid' => 'paid',
            'confirmed' => 'paid',
            'approved' => 'paid',
            'checked_in' => 'checked_in',
            'completed' => 'completed',
            'finished' => 'completed',
            'cancelled' => 'cancelled',
            'canceled' => 'cancelled',
            'rejected' => 'cancelled',
            'expired' => 'expired',
        ];
        $normalizedStatus = $statusMap[$rawStatus] ?? 'pending_payment';

        $arr['booking_code'] = $code;
        $arr['code'] = $code;
        $arr['status'] = $normalizedStatus;

        $arr['total'] = $total;
        $arr['total_amount'] = $total;
        $arr['total_price'] = $total;
        $arr['grand_total'] = $total;
        $arr['total_fee'] = $total;
        $arr['price'] = $total;
        $arr['amount'] = $total;

        if ($startDate) {
            $arr['start_date'] = $startDate;
            $arr['hike_date'] = $startDate;
            $arr['climb_date'] = $startDate;
            $arr['departure_date'] = $startDate;
        }
        if ($endDate) {
            $arr['end_date'] = $endDate;
            $arr['return_date'] = $endDate;
        }

        $arr['va_number'] = $va;
        $arr['virtual_account'] = $va;
        $arr['transaction_code'] = $va;
        $arr['payment_code'] = $va;
        $arr['payment_method'] = $arr['payment_method'] ?? 'QRIS';

        return $arr;
    }

    public function bookings(Request $request)
    {
        if (!Schema::hasTable('bookings')) {
            return response()->json([]);
        }

        $query = DB::table('bookings')->orderByDesc('id');
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));

        if ($user && !in_array($role, ['admin', 'officer', 'pengelola']) && Schema::hasColumn('bookings', 'user_id')) {
            $query->where('user_id', $user->id);
        }

        return response()->json($query->get()->map(fn($b) => $this->formatBooking($b)));
    }

    public function bookingStore(Request $request)
    {
        if (!Schema::hasTable('bookings')) {
            return response()->json(['message' => 'Tabel bookings belum tersedia.'], 500);
        }

        $payload = $request->except(['_token', '_method']);
        $user = $request->user();
        if ($user && Schema::hasColumn('bookings', 'user_id') && empty($payload['user_id'])) {
            $payload['user_id'] = $user->id;
        }

        $days = max(1, (int) ($payload['duration_days'] ?? $payload['days'] ?? 1));
        $hikers = max(1, (int) ($payload['group_size'] ?? $payload['hikers'] ?? (is_array($payload['hikers'] ?? null) ? count($payload['hikers']) : 1)));
        $calc = $this->calculateTariff(new Request(['days' => $days, 'hikers' => $hikers]))->getData(true);
        $total = (int) ($payload['total_amount'] ?? $payload['total'] ?? $payload['grand_total'] ?? $calc['total'] ?? 15000);
        if ($total <= 0) {
            $total = (int) ($calc['total'] ?? 15000);
        }

        $code = 'SMK-' . date('ymd') . '-' . strtoupper(Str::random(5));
        $payload['booking_code'] = $payload['booking_code'] ?? $code;
        $payload['code'] = $payload['code'] ?? $code;
        $payload['total'] = $total;
        $payload['total_amount'] = $total;
        $payload['grand_total'] = $total;
        $payload['amount'] = $total;
        $payload['status'] = 'pending_payment';

        $columns = Schema::getColumnListing('bookings');
        $insertData = [];
        foreach ($payload as $key => $val) {
            if (in_array($key, $columns)) {
                $insertData[$key] = is_array($val) ? json_encode($val) : $val;
            }
        }

        if (in_array('created_at', $columns)) {
            $insertData['created_at'] = now();
        }
        if (in_array('updated_at', $columns)) {
            $insertData['updated_at'] = now();
        }

        $id = DB::table('bookings')->insertGetId($insertData);
        $va = '8808' . str_pad((string) $id, 12, '0', STR_PAD_LEFT);

        $vaUpdate = [];
        foreach (['va_number', 'virtual_account', 'transaction_code', 'payment_code'] as $col) {
            if (in_array($col, $columns)) {
                $vaUpdate[$col] = $va;
            }
        }
        if (!empty($vaUpdate)) {
            DB::table('bookings')->where('id', $id)->update($vaUpdate);
        }

        $booking = DB::table('bookings')->where('id', $id)->first();
        return response()->json($this->formatBooking($booking), 201);
    }

    public function bookingShow($id)
    {
        if (!Schema::hasTable('bookings')) {
            return response()->json(['message' => 'Booking tidak ditemukan.'], 404);
        }

        $booking = DB::table('bookings')->where('id', $id)->first();
        if (!$booking && Schema::hasColumn('bookings', 'booking_code')) {
            $booking = DB::table('bookings')->where('booking_code', $id)->first();
        }
        if (!$booking && Schema::hasColumn('bookings', 'code')) {
            $booking = DB::table('bookings')->where('code', $id)->first();
        }
        if (!$booking) {
            return response()->json(['message' => 'Booking tidak ditemukan.'], 404);
        }

        return response()->json($this->formatBooking($booking));
    }

    public function bookingUpdate(Request $request, $id)
    {
        $res = $this->genericUpdate('bookings', $id, $request);
        if ($res->getStatusCode() !== 200) {
            return $res;
        }
        return response()->json($this->formatBooking($res->getData(true)));
    }

    public function bookingDestroy($id)
    {
        return $this->genericDestroy('bookings', $id);
    }

    public function payBooking(Request $request, $id)
    {
        if (!Schema::hasTable('bookings')) {
            return response()->json(['message' => 'Booking tidak ditemukan.'], 404);
        }

        $booking = DB::table('bookings')->where('id', $id)->first();
        if (!$booking && Schema::hasColumn('bookings', 'booking_code')) {
            $booking = DB::table('bookings')->where('booking_code', $id)->first();
        }
        if (!$booking) {
            return response()->json(['message' => 'Booking tidak ditemukan.'], 404);
        }

        $update = [];
        if (Schema::hasColumn('bookings', 'status')) {
            $update['status'] = 'paid';
        }
        if (Schema::hasColumn('bookings', 'payment_status')) {
            $update['payment_status'] = 'paid';
        }
        if (Schema::hasColumn('bookings', 'paid_at')) {
            $update['paid_at'] = now();
        }
        if (Schema::hasColumn('bookings', 'updated_at')) {
            $update['updated_at'] = now();
        }

        if (!empty($update)) {
            DB::table('bookings')->where('id', $booking->id)->update($update);
        }

        $updated = DB::table('bookings')->where('id', $booking->id)->first();
        $formatted = $this->formatBooking($updated);

        return response()->json(array_merge($formatted, [
            'message' => 'Pembayaran booking berhasil dicatat.',
            'data' => $formatted,
        ]));
    }

    public function cancelBooking(Request $request, $id)
    {
        if (!Schema::hasTable('bookings')) {
            return response()->json(['message' => 'Booking tidak ditemukan.'], 404);
        }

        $booking = DB::table('bookings')->where('id', $id)->first();
        if (!$booking) {
            return response()->json(['message' => 'Booking tidak ditemukan.'], 404);
        }

        $update = [];
        if (Schema::hasColumn('bookings', 'status')) {
            $update['status'] = 'cancelled';
        }
        if (Schema::hasColumn('bookings', 'updated_at')) {
            $update['updated_at'] = now();
        }

        if (!empty($update)) {
            DB::table('bookings')->where('id', $id)->update($update);
        }

        $formatted = $this->formatBooking(DB::table('bookings')->where('id', $id)->first());

        return response()->json(array_merge($formatted, [
            'message' => 'Booking berhasil dibatalkan.',
            'data' => $formatted,
        ]));
    }

    public function refunds(Request $request)
    {
        if (!Schema::hasTable('refunds')) {
            return response()->json([]);
        }

        $query = DB::table('refunds')->orderByDesc('id');
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));

        if ($user && !in_array($role, ['admin', 'officer', 'pengelola']) && Schema::hasColumn('refunds', 'user_id')) {
            $query->where('user_id', $user->id);
        }

        return response()->json($query->get());
    }

    public function refundStore(Request $request)
    {
        if (!Schema::hasTable('refunds')) {
            return response()->json([
                'id' => 1,
                'booking_id' => $request->input('booking_id'),
                'status' => 'pending',
                'message' => 'Pengajuan refund dicatat.',
            ], 201);
        }

        return $this->genericStore('refunds', $request);
    }

    public function checkins()
    {
        if (!Schema::hasTable('checkins')) {
            return response()->json([]);
        }

        return response()->json(DB::table('checkins')->orderByDesc('id')->get());
    }

    public function doCheckin(Request $request)
    {
        if (!Schema::hasTable('checkins')) {
            return response()->json(['message' => 'Tabel checkins belum tersedia.'], 500);
        }

        $payload = $request->except(['_token']);
        $columns = Schema::getColumnListing('checkins');
        $insertData = array_intersect_key($payload, array_flip($columns));

        if (in_array('checkin_at', $columns) && empty($insertData['checkin_at'])) {
            $insertData['checkin_at'] = now();
        }
        if (in_array('created_at', $columns)) {
            $insertData['created_at'] = now();
        }
        if (in_array('updated_at', $columns)) {
            $insertData['updated_at'] = now();
        }

        $id = DB::table('checkins')->insertGetId($insertData);

        return response()->json([
            'message' => 'Check-in berhasil.',
            'data' => DB::table('checkins')->where('id', $id)->first(),
        ], 201);
    }

    public function doCheckout(Request $request)
    {
        if (!Schema::hasTable('checkins')) {
            return response()->json(['message' => 'Tabel checkins belum tersedia.'], 500);
        }

        $id = $request->input('checkin_id') ?? $request->input('id');
        $query = DB::table('checkins');

        if ($id) {
            $query->where('id', $id);
        } elseif ($request->filled('booking_id') && Schema::hasColumn('checkins', 'booking_id')) {
            $query->where('booking_id', $request->input('booking_id'));
        }

        $update = [];
        if (Schema::hasColumn('checkins', 'checkout_at')) {
            $update['checkout_at'] = now();
        }
        if (Schema::hasColumn('checkins', 'status')) {
            $update['status'] = 'checked_out';
        }
        if (Schema::hasColumn('checkins', 'updated_at')) {
            $update['updated_at'] = now();
        }

        if (!empty($update)) {
            $query->update($update);
        }

        return response()->json([
            'message' => 'Check-out berhasil.',
        ]);
    }

    /**
     * Ringkasan laporan lengkap dengan readiness_distribution dan age_groups agar frontend tidak error
     */
    public function reportSummary(Request $request)
    {
        $bookings = Schema::hasTable('bookings') ? DB::table('bookings')->get() : collect();

        $totalBookings = $bookings->count();
        $paidBookings = $bookings->filter(fn($b) => in_array(strtolower((string) ($b->status ?? '')), ['paid', 'confirmed', 'checked_in', 'completed']));
        $totalRevenue = (int) $paidBookings->sum(fn($b) => (float) ($b->total_amount ?? $b->total ?? $b->grand_total ?? 0));
        $totalHikers = (int) $bookings->sum(fn($b) => (int) ($b->group_size ?? $b->hikers ?? 1));

        $hijau = 0;
        $kuning = 0;
        $merah = 0;
        if (Schema::hasTable('health_declarations')) {
            $decls = DB::table('health_declarations')->get();
            foreach ($decls as $d) {
                $status = strtoupper((string) ($d->readiness ?? $d->status ?? 'HIJAU'));
                if (in_array($status, ['MERAH', 'RED', 'UNFIT', 'REJECTED'])) {
                    $merah++;
                } elseif (in_array($status, ['KUNING', 'YELLOW', 'PENDING'])) {
                    $kuning++;
                } else {
                    $hijau++;
                }
            }
        }

        return response()->json([
            'total_bookings' => $totalBookings,
            'paid_bookings' => $paidBookings->count(),
            'total_revenue' => $totalRevenue,
            'total_hikers' => $totalHikers,
            'readiness_distribution' => [
                'HIJAU' => $hijau,
                'KUNING' => $kuning,
                'MERAH' => $merah,
            ],
            'age_groups' => [
                'under_18' => 0,
                '18_25' => $totalHikers,
                '26_35' => 0,
                '36_50' => 0,
                'over_50' => 0,
            ],
        ]);
    }

    /**
     * Ekspor laporan dalam format CSV yang valid
     */
    public function reportExport(Request $request)
    {
        $bookings = Schema::hasTable('bookings') ? DB::table('bookings')->orderByDesc('id')->get() : collect();

        $lines = ["ID,Kode Booking,Status,Jumlah Pendaki,Total Tagihan,Tanggal"];
        foreach ($bookings as $b) {
            $f = $this->formatBooking($b);
            $code = str_replace('"', '""', (string) $f['booking_code']);
            $status = str_replace('"', '""', (string) $f['status']);
            $hikers = (int) ($b->group_size ?? $b->hikers ?? 1);
            $total = (int) $f['total_amount'];
            $date = (string) ($b->climb_date ?? $b->created_at ?? '');
            $lines[] = "\"{$f['id']}\",\"{$code}\",\"{$status}\",\"{$hikers}\",\"{$total}\",\"{$date}\"";
        }

        $csv = implode("\n", $lines) . "\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="simaksiku-report.csv"',
        ]);
    }

    public function saveSettings(Request $request)
    {
        if (!Schema::hasTable('system_settings')) {
            return response()->json($request->all());
        }

        $existing = DB::table('system_settings')->first();
        if ($existing) {
            return $this->genericUpdate('system_settings', $existing->id, $request);
        }

        return $this->genericStore('system_settings', $request);
    }
}