<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Baca kondisi jalur (publik). Tulis (POST/PUT/PATCH/DELETE) ada di AdminResourceController. */
class TrailConditionController extends Controller
{
    private function base()
    {
        return DB::table('trail_conditions as c')
            ->leftJoin('trails as t', 't.id', '=', 'c.trail_id')
            ->select('c.*', 't.name as trail_name', 't.mountain_id');
    }

    public function index(Request $request)
    {
        $q = $this->base();
        if ($request->filled('trail_id')) {
            $q->where('c.trail_id', $request->query('trail_id'));
        }
        if ($request->filled('mountain_id')) {
            $q->where('t.mountain_id', $request->query('mountain_id'));
        }
        if ($request->filled('severity')) {
            $q->where('c.severity', $request->query('severity'));
        }
        if ($request->filled('active')) {
            $q->where('c.active', filter_var($request->query('active'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->boolean('current')) { // hanya yang aktif dan belum kedaluwarsa
            $q->where('c.active', true)->where(fn($w) => $w->whereNull('c.valid_until')->orWhere('c.valid_until', '>=', now()->toDateString()));
        }

        return response()->json($q->orderByDesc('c.id')->get());
    }

    public function show(int $id)
    {
        $row = $this->base()->where('c.id', $id)->first();
        abort_unless($row, 404, 'Kondisi jalur tidak ditemukan.');

        return response()->json($row);
    }
}
