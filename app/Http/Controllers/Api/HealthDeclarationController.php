<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HealthDeclarationController extends Controller
{
    private function authorizeStaff(Request $request): void
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'officer'], true), 403, 'Hanya admin/officer.');
    }

    private function base()
    {
        return DB::table('health_declarations as h')
            ->leftJoin('bookings as b', 'b.id', '=', 'h.booking_id')
            ->leftJoin('users as u', 'u.id', '=', 'h.user_id')
            ->select('h.*', 'b.booking_code', 'b.hiking_date', 'b.mountain_id', 'b.trail_id', 'b.group_size',
                'u.name as user_name', 'u.email as user_email', 'u.phone as user_phone');
    }

    /** Antrean verifikasi: default status pending, terlama dulu. */
    public function queue(Request $request)
    {
        $this->authorizeStaff($request);
        $query = $this->base()->where('h.status', $request->query('status', 'pending'));
        if ($request->filled('booking_id')) {
            $query->where('h.booking_id', $request->query('booking_id'));
        }

        return response()->json($query->orderBy('h.created_at')->orderBy('h.id')->get());
    }

    /** Pendaki mengirim deklarasi untuk booking miliknya. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'booking_id' => ['required', 'integer', Rule::exists('bookings', 'id')],
            'body_temperature' => ['nullable', 'numeric', 'between:30,45'],
            'blood_pressure' => ['nullable', 'string', 'max:20'],
            'conditions' => ['nullable', 'string'],
            'document_url' => ['nullable', 'string', 'max:2048'],
            'notes' => ['nullable', 'string'],
        ]);
        $user = $request->user();
        $booking = DB::table('bookings')->find($data['booking_id']);
        abort_unless(
            in_array($user->role, ['admin', 'officer'], true) || (int) $booking->user_id === (int) $user->id,
            403,
            'Booking bukan milik Anda.'
        );

        $id = DB::table('health_declarations')->insertGetId($data + [
            'user_id' => $booking->user_id ?? $user->id,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json($this->base()->where('h.id', $id)->first(), 201);
    }

    public function review(Request $request, int $id)
    {
        $this->authorizeStaff($request);
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'notes' => ['nullable', 'string'],
        ]);
        abort_unless(DB::table('health_declarations')->where('id', $id)->exists(), 404, 'Deklarasi tidak ditemukan.');

        DB::table('health_declarations')->where('id', $id)->update($data + [
            'reviewed_by' => $request->user()->name,
            'reviewed_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json($this->base()->where('h.id', $id)->first());
    }
}
