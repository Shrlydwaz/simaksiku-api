<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GuideController extends Controller
{
    private function authorizeStaff(Request $request): void
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'officer'], true), 403, 'Hanya admin/officer yang dapat mengelola pemandu.');
    }

    private function rules(bool $partial): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            'mountain_id' => [$req, 'integer', Rule::exists('mountains', 'id')],
            'name' => [$req, 'string', 'max:255'],
            'type' => ['sometimes', Rule::in(['guide', 'porter'])],
            'license_no' => ['nullable', 'string', 'max:255'],
            'cert_expiry' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(['aktif', 'nonaktif'])],
        ];
    }

    public function store(Request $request)
    {
        $this->authorizeStaff($request);
        $data = $request->validate($this->rules(false));
        $id = DB::table('guides')->insertGetId($data);

        return response()->json(DB::table('guides')->find($id), 201);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeStaff($request);
        abort_unless(DB::table('guides')->where('id', $id)->exists(), 404, 'Pemandu tidak ditemukan.');
        $data = $request->validate($this->rules(true));
        if ($data) {
            DB::table('guides')->where('id', $id)->update($data);
        }

        return response()->json(DB::table('guides')->find($id));
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeStaff($request);
        abort_unless(DB::table('guides')->where('id', $id)->delete(), 404, 'Pemandu tidak ditemukan.');

        return response()->json(['message' => 'Pemandu dihapus.']);
    }
}
