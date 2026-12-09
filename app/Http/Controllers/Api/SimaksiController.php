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

    public function mountains()
    {
        if (!Schema::hasTable('mountains')) {
            return response()->json([]);
        }

        return response()->json(DB::table('mountains')->orderBy('id')->get()->map(fn($m) => $this->mountainCard($m))->values());
    }

    /** Data kartu beranda: baris gunung + ringkasan jalur, penutupan, dan kondisi terkini. */
    private function mountainCard($m): array
    {
        $card = (array) $m;
        $today = now()->toDateString();
        $trails = Schema::hasTable('trails') ? DB::table('trails')->where('mountain_id', $m->id)->get() : collect();
        $trailIds = $trails->pluck('id');

        $closure = Schema::hasTable('trail_closures') && DB::table('trail_closures')
            ->where('mountain_id', $m->id)->where('active', true)
            ->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)
            ->whereNull('trail_id')->exists();

        $rank = ['normal' => 0, 'waspada' => 1, 'bahaya' => 2];
        $severity = 'normal';
        if (Schema::hasTable('trail_conditions') && $trailIds->isNotEmpty()) {
            $conds = DB::table('trail_conditions')->whereIn('trail_id', $trailIds)->where('active', true)
                ->where(fn($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $today))
                ->pluck('severity');
            foreach ($conds as $c) {
                if (($rank[$c] ?? 0) > $rank[$severity]) {
                    $severity = $c;
                }
            }
        }

        return $card + [
            'trail_count' => $trails->count(),
            'open_trail_count' => $trails->where('status', 'buka')->count(),
            'daily_quota' => (int) $trails->sum('daily_quota'),
            'is_closed' => $closure || ($m->status ?? 'buka') !== 'buka',
            'condition_severity' => $severity,
        ];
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

        return response()->json($this->mountainCard($mountain));
    }

    public function trails(Request $request)
    {
        if (!Schema::hasTable('trails')) {
            return response()->json([]);
        }

        $query = DB::table('trails');
        if ($request->filled('mountain_id')) {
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

    public function trailPoints(Request $request)
    {
        if (!Schema::hasTable('trail_points')) {
            return response()->json([]);
        }

        $query = DB::table('trail_points');
        if ($request->filled('trail_id')) {
            $query->where('trail_id', $request->query('trail_id'));
        }

        return response()->json($query->get());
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
        return response()->json($this->computeTariff(
            (int) $request->input('days', $request->input('duration_days', 1)),
            (int) $request->input('hikers', $request->input('group_size', 1))
        ));
    }

    private function computeTariff(int $days, int $hikers): array
    {
        $days = max(1, $days);
        $hikers = max(1, $hikers);

        $components = Schema::hasTable('tariff_components')
            ? DB::table('tariff_components')->get()
            : collect();

        $qty = $hikers * $days;
        $lineItems = [];
        foreach ($components as $comp) {
            if (isset($comp->active) && !$comp->active) {
                continue;
            }
            $rate = (float) ($comp->amount ?? $comp->price ?? $comp->tariff ?? 0);
            if ($rate <= 0) {
                continue;
            }
            $lineItems[] = [
                'id' => $comp->id ?? null,
                'name' => $comp->name ?? 'Komponen tarif',
                'unit' => $comp->unit ?? 'per_orang_per_hari',
                'rate' => $rate,
                'quantity' => $qty,
                'amount' => $rate * $qty,
            ];
        }

        if (!$lineItems) {
            $rate = 0;
            $name = 'Tarif masuk';
            if (Schema::hasTable('tariff_rules')) {
                $rule = DB::table('tariff_rules')->where('active', true)->first() ?? DB::table('tariff_rules')->first();
                $rate = (float) ($rule->amount ?? $rule->price ?? $rule->base_tariff ?? 0);
                $name = $rule->name ?? $name;
            }
            $rate = $rate > 0 ? $rate : 15000;
            $lineItems[] = [
                'id' => null, 'name' => $name, 'unit' => 'per_orang_per_hari',
                'rate' => $rate, 'quantity' => $qty, 'amount' => $rate * $qty,
            ];
        }

        $perPersonPerDay = array_sum(array_column($lineItems, 'rate'));
        $total = array_sum(array_column($lineItems, 'amount'));

        // lineItems (camelCase) dipakai BookingPage.tsx; line_items untuk konsumen snake_case.
        return [
            'days' => $days,
            'hikers' => $hikers,
            'rate_per_person_per_day' => $perPersonPerDay,
            'lineItems' => $lineItems,
            'line_items' => $lineItems,
            'subtotal' => $total,
            'total' => $total,
            'totalAmount' => $total,
        ];
    }

    private function newBookingCode(): string
    {
        do {
            $code = 'SMK-' . now()->format('ymd') . '-' . strtoupper(Str::random(5));
        } while (DB::table('bookings')->where('booking_code', $code)->exists());

        return $code;
    }

    /** Virtual account simulasi: prefix 8808 + id booking 12 digit. Belum terhubung ke payment gateway. */
    private function vaFor(int $id): string
    {
        return '8808' . str_pad((string) $id, 12, '0', STR_PAD_LEFT);
    }

    /** Booking lama / baru yang belum punya kode atau VA dilengkapi dan disimpan. */
    private function ensureBookingIdentifiers($booking)
    {
        if (!$booking) {
            return $booking;
        }
        $update = [];
        if (empty($booking->booking_code)) {
            $update['booking_code'] = $this->newBookingCode();
        }
        if (Schema::hasColumn('bookings', 'virtual_account') && empty($booking->virtual_account)) {
            $update['virtual_account'] = $this->vaFor((int) $booking->id);
        }
        if (!is_numeric($booking->total_amount ?? null) || (float) $booking->total_amount <= 0) {
            $update['total_amount'] = $this->computeTariff((int) ($booking->duration_days ?? 1), (int) ($booking->group_size ?? 1))['total'];
        }
        if ($update) {
            DB::table('bookings')->where('id', $booking->id)->update($update);
            $booking = DB::table('bookings')->where('id', $booking->id)->first();
        }

        return $booking;
    }

    /** Bentuk respons booking yang konsisten: alias kode, VA, dan total (angka). */
    private function presentBooking($booking, ?array $tariff = null): array
    {
        $b = (array) $booking;
        $total = is_numeric($b['total_amount'] ?? null) ? (float) $b['total_amount'] : 0.0;
        $code = $b['booking_code'] ?? null;
        $va = $b['virtual_account'] ?? (isset($b['id']) ? $this->vaFor((int) $b['id']) : null);
        $tariff ??= $this->computeTariff((int) ($b['duration_days'] ?? 1), (int) ($b['group_size'] ?? 1));

        $method = $b['payment_method'] ?? null;
        // Referensi QRIS simulasi (belum dari payment gateway).
        $qris = $code ? 'SIMAKSIKU-QRIS-' . $code : null;
        $txn = $va;

        return array_merge($b, [
            'total_amount' => $total,
            'total' => $total,
            'grand_total' => $total,
            'amount' => $total,
            'total_price' => $total,
            'total_tagihan' => $total,
            'nominal' => $total,
            'booking_code' => $code,
            'code' => $code,
            'virtual_account' => $va,
            'va_number' => $va,
            'payment_code' => $va,
            'transaction_id' => $txn,
            'transaction_code' => $txn,
            'transaction_no' => $txn,
            'qris_code' => $qris,
            'qr_string' => $qris,
            'payment_method' => $method,
            'payment' => [
                'method' => $method,
                'status' => $b['payment_status'] ?? 'unpaid',
                'amount' => $total,
                'total' => $total,
                'virtual_account' => $va,
                'va_number' => $va,
                'payment_code' => $va,
                'transaction_code' => $txn,
                'qris_code' => $qris,
                'expires_at' => $b['payment_expires_at'] ?? null,
            ],
            'lineItems' => $tariff['lineItems'],
            'line_items' => $tariff['lineItems'],
        ]);
    }

    public function bookings(Request $request)
    {
        if (!Schema::hasTable('bookings')) {
            return response()->json([]);
        }

        $query = DB::table('bookings');
        $user = $request->user();
        if ($user && Schema::hasColumn('bookings', 'user_id')) {
            $query->where('user_id', $user->id);
        }

        return response()->json($query->get()->map(fn($b) => $this->presentBooking($this->ensureBookingIdentifiers($b)))->values());
    }

    public function bookingStore(Request $request)
    {
        if (!Schema::hasTable('bookings')) {
            return response()->json(['message' => 'Tabel bookings belum tersedia.'], 500);
        }

        $payload = $request->except(['_token']);
        $user = $request->user();
        if ($user && Schema::hasColumn('bookings', 'user_id') && empty($payload['user_id'])) {
            $payload['user_id'] = $user->id;
        }

        $columns = Schema::getColumnListing('bookings');
        $insertData = array_intersect_key($payload, array_flip($columns));

        if (in_array('status', $columns) && empty($insertData['status'])) {
            $insertData['status'] = 'pending_payment';
        }
        if (in_array('created_at', $columns)) {
            $insertData['created_at'] = now();
        }
        if (in_array('updated_at', $columns)) {
            $insertData['updated_at'] = now();
        }

        // Total dihitung server dari tarif; nilai dari klien tidak dipercaya.
        $tariff = $this->computeTariff(
            (int) ($insertData['duration_days'] ?? 1),
            (int) ($insertData['group_size'] ?? 1)
        );
        $insertData['total_amount'] = $tariff['total'];
        $insertData['booking_code'] = $this->newBookingCode();
        if (in_array('payment_status', $columns) && empty($insertData['payment_status'])) {
            $insertData['payment_status'] = 'unpaid';
        }
        if (in_array('payment_expires_at', $columns)) {
            $minutes = (int) (Schema::hasTable('system_settings') ? DB::table('system_settings')->value('payment_expiry_minutes') : 0);
            $insertData['payment_expires_at'] = now()->addMinutes($minutes > 0 ? $minutes : 60);
        }

        $id = DB::table('bookings')->insertGetId($insertData);
        $booking = $this->ensureBookingIdentifiers(DB::table('bookings')->where('id', $id)->first());

        return response()->json($this->presentBooking($booking, $tariff), 201);
    }

    public function bookingShow($id)
    {
        if (!Schema::hasTable('bookings')) {
            return response()->json(['message' => 'Booking tidak ditemukan.'], 404);
        }

        $booking = DB::table('bookings')->where('id', $id)->first();
        if (!$booking) {
            return response()->json(['message' => 'Booking tidak ditemukan.'], 404);
        }

        return response()->json($this->presentBooking($this->ensureBookingIdentifiers($booking)));
    }

    public function payBooking(Request $request, $id)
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
            DB::table('bookings')->where('id', $id)->update($update);
        }

        return response()->json([
            'message' => 'Pembayaran booking berhasil dicatat.',
            'data' => $this->presentBooking(DB::table('bookings')->where('id', $id)->first()),
        ]);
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

        return response()->json([
            'message' => 'Booking berhasil dibatalkan.',
            'data' => $this->presentBooking(DB::table('bookings')->where('id', $id)->first()),
        ]);
    }

    public function checkins()
    {
        if (!Schema::hasTable('checkins')) {
            return response()->json([]);
        }

        return response()->json(DB::table('checkins')->get());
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

    private function reportBookingsQuery(Request $request)
    {
        $query = DB::table('bookings');
        $user = $request->user();

        // Non-admin/officer hanya melihat booking miliknya sendiri.
        if ($user && !in_array($user->role ?? 'user', ['admin', 'officer'], true)) {
            $query->where('user_id', $user->id);
        }
        if ($request->filled('from')) {
            $query->whereDate('hiking_date', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('hiking_date', '<=', $request->input('to'));
        }
        if ($request->filled('mountain_id')) {
            $query->where('mountain_id', $request->input('mountain_id'));
        }

        return $query;
    }

    public function reportSummary(Request $request)
    {
        $empty = [
            'total_bookings' => 0,
            'total_hikers' => 0,
            'total_revenue' => 0,
            'paid_bookings' => 0,
            'by_status' => [],
            'by_mountain' => [],
            'by_month' => [],
            'readiness_distribution' => ['HIJAU' => 0, 'KUNING' => 0, 'MERAH' => 0],
        ];
        if (!Schema::hasTable('bookings')) {
            return response()->json($empty);
        }

        $rows = $this->reportBookingsQuery($request)->get();
        $paid = $rows->where('payment_status', 'paid');
        $mountains = Schema::hasTable('mountains')
            ? DB::table('mountains')->pluck('name', 'id')
            : collect();

        return response()->json([
            'total_bookings' => $rows->count(),
            'total_hikers' => (int) $rows->sum('group_size'),
            'total_revenue' => (float) $paid->sum('total_amount'),
            'paid_bookings' => $paid->count(),
            'by_status' => $rows->groupBy('status')->map->count(),
            'by_mountain' => $rows->groupBy('mountain_id')->map(fn($g, $id) => [
                'mountain_id' => $id,
                'mountain' => $mountains[$id] ?? null,
                'bookings' => $g->count(),
                'hikers' => (int) $g->sum('group_size'),
            ])->values(),
            'readiness_distribution' => $this->readinessDistribution($rows),
            'by_month' => $rows->filter(fn($r) => $r->hiking_date)
                ->groupBy(fn($r) => substr($r->hiking_date, 0, 7))
                ->map(fn($g) => ['bookings' => $g->count(), 'hikers' => (int) $g->sum('group_size')])
                ->sortKeys(),
        ]);
    }

    /**
     * Kesiapan pendaki per booking aktif (bukan cancelled), dari status deklarasi kesehatan terbaru:
     * HIJAU = approved, KUNING = pending atau belum ada deklarasi, MERAH = rejected.
     */
    private function readinessDistribution($bookings): array
    {
        $dist = ['HIJAU' => 0, 'KUNING' => 0, 'MERAH' => 0];
        $active = $bookings->filter(fn($b) => ($b->status ?? '') !== 'cancelled');
        if ($active->isEmpty()) {
            return $dist;
        }

        $latest = Schema::hasTable('health_declarations')
            ? DB::table('health_declarations')->whereIn('booking_id', $active->pluck('id'))
                ->orderBy('id')->get()->keyBy('booking_id')->map->status
            : collect();

        foreach ($active as $b) {
            $status = $latest[$b->id] ?? null;
            $key = match ($status) {
                'approved' => 'HIJAU',
                'rejected' => 'MERAH',
                default => 'KUNING',
            };
            $dist[$key]++;
        }

        return $dist;
    }

    public function reportExport(Request $request)
    {
        $columns = ['booking_code', 'user_id', 'mountain_id', 'trail_id', 'hiking_date',
            'duration_days', 'group_size', 'total_amount', 'status', 'payment_status', 'paid_at', 'created_at'];
        $rows = Schema::hasTable('bookings')
            ? $this->reportBookingsQuery($request)->orderBy('id')->get()
            : collect();

        return response()->streamDownload(function () use ($columns, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns);
            foreach ($rows as $row) {
                // Cegah CSV formula injection pada nilai teks.
                fputcsv($out, array_map(function ($c) use ($row) {
                    $v = $row->{$c} ?? '';
                    return is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
                }, $columns));
            }
            fclose($out);
        }, 'laporan-booking-' . date('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Segmen jalur diturunkan dari trail_points yang berurutan (order_no) pada tiap jalur:
     * satu segmen = dua pos berurutan. Tidak ada tabel trail_segments terpisah.
     */
    public function trailSegments(Request $request)
    {
        if (!Schema::hasTable('trail_points') || !Schema::hasTable('trails')) {
            return response()->json([]);
        }

        $trails = DB::table('trails');
        if ($request->filled('mountain_id')) {
            $trails->where('mountain_id', $request->query('mountain_id'));
        }
        if ($request->filled('trail_id')) {
            $trails->where('id', $request->query('trail_id'));
        }
        $trails = $trails->get()->keyBy('id');
        if ($trails->isEmpty()) {
            return response()->json([]);
        }

        $points = DB::table('trail_points')
            ->whereIn('trail_id', $trails->keys())
            ->orderBy('trail_id')->orderBy('order_no')->orderBy('id')
            ->get()->groupBy('trail_id');

        $segments = [];
        foreach ($points as $trailId => $list) {
            $list = $list->values();
            for ($i = 0; $i < $list->count() - 1; $i++) {
                $a = $list[$i];
                $b = $list[$i + 1];
                $trail = $trails[$trailId];
                $segments[] = [
                    'id' => $trailId . '-' . ($i + 1),
                    'trail_id' => (int) $trailId,
                    'mountain_id' => (int) $trail->mountain_id,
                    'trail_name' => $trail->name,
                    'order_no' => $i + 1,
                    'name' => $a->name . ' - ' . $b->name,
                    'from_point_id' => $a->id,
                    'from_point' => $a->name,
                    'to_point_id' => $b->id,
                    'to_point' => $b->name,
                    'from_elevation_mdpl' => $a->elevation_mdpl,
                    'to_elevation_mdpl' => $b->elevation_mdpl,
                    'elevation_gain_m' => ($a->elevation_mdpl !== null && $b->elevation_mdpl !== null)
                        ? $b->elevation_mdpl - $a->elevation_mdpl : null,
                ];
            }
        }

        return response()->json($segments);
    }
}
