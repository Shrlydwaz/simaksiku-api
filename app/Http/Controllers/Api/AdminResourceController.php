<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * CRUD admin generik untuk tabel master. Kolom divalidasi per resource;
 * hanya admin/officer yang boleh. GET tetap lewat endpoint publik/yang sudah ada.
 */
class AdminResourceController extends Controller
{
    private function resources(): array
    {
        $status = ['buka', 'tutup'];

        return [
            'mountains' => ['table' => 'mountains', 'rules' => [
                'name' => ['string', 'max:255'],
                'location' => ['nullable', 'string', 'max:255'],
                'elevation_mdpl' => ['nullable', 'integer', 'min:0'],
                'description' => ['nullable', 'string'],
                'status' => [Rule::in($status)],
            ], 'required' => ['name']],
            'trails' => ['table' => 'trails', 'rules' => [
                'mountain_id' => ['integer', Rule::exists('mountains', 'id')],
                'name' => ['string', 'max:255'],
                'difficulty' => ['nullable', 'string', 'max:255'],
                'daily_quota' => ['integer', 'min:0'],
                'status' => [Rule::in($status)],
                'description' => ['nullable', 'string'],
            ], 'required' => ['mountain_id', 'name']],
            'tariff-rules' => ['table' => 'tariff_rules', 'rules' => [
                'name' => ['string', 'max:255'],
                'visitor_type' => ['string', 'max:50'],
                'day_type' => ['string', 'max:50'],
                'amount' => ['numeric', 'min:0'],
                'active' => ['boolean'],
            ], 'required' => ['name', 'amount']],
            'tariff-components' => ['table' => 'tariff_components', 'rules' => [
                'name' => ['string', 'max:255'],
                'unit' => ['string', 'max:50'],
                'amount' => ['numeric', 'min:0'],
                'active' => ['boolean'],
            ], 'required' => ['name', 'amount']],
            'announcements' => ['table' => 'announcements', 'rules' => [
                'title' => ['string', 'max:255'],
                'content' => ['string'],
                'active' => ['boolean'],
            ], 'required' => ['title', 'content']],
            'trail-conditions' => ['table' => 'trail_conditions', 'rules' => [
                'trail_id' => ['integer', Rule::exists('trails', 'id')],
                'condition_type' => ['string', 'max:50'],
                'severity' => [Rule::in(['normal', 'waspada', 'bahaya'])],
                'description' => ['nullable', 'string'],
                'reported_at' => ['nullable', 'date'],
                'valid_until' => ['nullable', 'date'],
                'active' => ['boolean'],
            ], 'required' => ['trail_id'], 'stamp' => 'reported_by'],
            'trail-closures' => ['table' => 'trail_closures', 'rules' => [
                'mountain_id' => ['integer', Rule::exists('mountains', 'id')],
                'trail_id' => ['nullable', 'integer', Rule::exists('trails', 'id')],
                'closure_type' => ['string', 'max:50'],
                'start_date' => ['date'],
                'end_date' => ['date', 'after_or_equal:start_date'],
                'reason' => ['string'],
                'active' => ['boolean'],
            ], 'required' => ['mountain_id', 'start_date', 'end_date', 'reason'], 'stamp' => 'created_by'],
            'blacklist' => ['table' => 'blacklist', 'rules' => [
                'id_number' => ['string', 'max:255'],
                'name' => ['string', 'max:255'],
                'reason' => ['string'],
                'violation_type' => ['string', 'max:50'],
                'active' => ['boolean'],
                'start_date' => ['date'],
                'end_date' => ['nullable', 'date'],
            ], 'required' => ['id_number', 'name', 'reason', 'start_date'], 'stamp' => 'created_by'],
            'incidents' => ['table' => 'incidents', 'rules' => [
                'booking_id' => ['nullable', 'integer'],
                'title' => ['string', 'max:255'],
                'description' => ['nullable', 'string'],
                'status' => ['string', 'max:50'],
            ], 'required' => ['title']],
        ];
    }

    private function resolve(Request $request, string $resource): array
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'officer'], true), 403, 'Hanya admin/officer.');
        $cfg = $this->resources()[$resource] ?? null;
        abort_unless($cfg, 404);

        return $cfg;
    }

    private function validated(Request $request, array $cfg, bool $partial): array
    {
        $rules = [];
        foreach ($cfg['rules'] as $field => $r) {
            $first = in_array($field, $cfg['required'], true) && !$partial ? 'required' : ($partial ? 'sometimes' : 'nullable');
            // 'nullable' sudah ada di rules bila kolom boleh null; hindari bentrok.
            $rules[$field] = in_array('nullable', $r, true) ? array_merge(['sometimes'], $r) : array_merge([$first], $r);
        }

        return $request->validate($rules);
    }

    private function touch(array $data, string $table, bool $creating, Request $request, array $cfg): array
    {
        if ($creating && Schema::hasColumn($table, 'created_at')) {
            $data['created_at'] = now();
        }
        if (Schema::hasColumn($table, 'updated_at')) {
            $data['updated_at'] = now();
        }
        if ($creating && !empty($cfg['stamp'])) {
            $data[$cfg['stamp']] = $request->user()->name;
        }

        return $data;
    }

    public function store(Request $request, string $resource)
    {
        $cfg = $this->resolve($request, $resource);
        $data = $this->touch($this->validated($request, $cfg, false), $cfg['table'], true, $request, $cfg);
        $id = DB::table($cfg['table'])->insertGetId($data);

        return response()->json(DB::table($cfg['table'])->find($id), 201);
    }

    public function update(Request $request, string $resource, int $id)
    {
        $cfg = $this->resolve($request, $resource);
        abort_unless(DB::table($cfg['table'])->where('id', $id)->exists(), 404, 'Data tidak ditemukan.');
        $data = $this->validated($request, $cfg, true);
        if ($data) {
            DB::table($cfg['table'])->where('id', $id)->update($this->touch($data, $cfg['table'], false, $request, $cfg));
        }

        return response()->json(DB::table($cfg['table'])->find($id));
    }

    public function destroy(Request $request, string $resource, int $id)
    {
        $cfg = $this->resolve($request, $resource);
        abort_unless(DB::table($cfg['table'])->where('id', $id)->exists(), 404, 'Data tidak ditemukan.');

        if ($resource === 'mountains' && DB::table('trails')->where('mountain_id', $id)->exists()) {
            return response()->json(['message' => 'Gunung masih memiliki jalur. Hapus jalurnya dulu.'], 409);
        }

        if ($resource === 'trails') {
            // Tidak ada FK di skema, jadi bersihkan anak-anaknya sendiri dalam satu transaksi.
            if (DB::table('bookings')->where('trail_id', $id)->exists()) {
                return response()->json([
                    'message' => 'Jalur sudah punya booking dan tidak dapat dihapus. Ubah status menjadi tutup.',
                ], 409);
            }
            DB::transaction(function () use ($id) {
                DB::table('trail_points')->where('trail_id', $id)->delete();
                DB::table('quotas')->where('trail_id', $id)->delete();
                DB::table('trail_closures')->where('trail_id', $id)->delete();
                DB::table('trail_conditions')->where('trail_id', $id)->delete();
                DB::table('trails')->where('id', $id)->delete();
            });

            return response()->json(['message' => 'Jalur dihapus.']);
        }

        DB::table($cfg['table'])->where('id', $id)->delete();

        return response()->json(['message' => 'Data dihapus.']);
    }
}
