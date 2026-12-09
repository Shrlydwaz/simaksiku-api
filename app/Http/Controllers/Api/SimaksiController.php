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

        return response()->json(DB::table('mountains')->get());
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

        return response()->json($mountain);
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
        $days = max(1, (int) $request->input('days', $request->input('duration_days', 1)));
        $hikers = max(1, (int) $request->input('hikers', $request->input('group_size', 1)));

        $components = Schema::hasTable('tariff_components')
            ? DB::table('tariff_components')->get()
            : collect();

        $perPersonPerDay = 0;
        foreach ($components as $comp) {
            $rate = (float) ($comp->amount ?? $comp->price ?? $comp->tariff ?? 0);
            $perPersonPerDay += $rate;
        }

        if ($perPersonPerDay <= 0 && Schema::hasTable('tariff_rules')) {
            $rule = DB::table('tariff_rules')->first();
            $perPersonPerDay = (float) ($rule->amount ?? $rule->price ?? $rule->base_tariff ?? 15000);
        }

        if ($perPersonPerDay <= 0) {
            $perPersonPerDay = 15000;
        }

        $total = $perPersonPerDay * $hikers * $days;

        return response()->json([
            'days' => $days,
            'hikers' => $hikers,
            'rate_per_person_per_day' => $perPersonPerDay,
            'total' => $total,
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

        return response()->json($query->get());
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

        $id = DB::table('bookings')->insertGetId($insertData);
        $booking = DB::table('bookings')->where('id', $id)->first();

        return response()->json($booking, 201);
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

        return response()->json($booking);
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
            'data' => DB::table('bookings')->where('id', $id)->first(),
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
            'data' => DB::table('bookings')->where('id', $id)->first(),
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
}
