<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    private function actAs(string $role): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => "$role@example.com", 'role' => $role,
            'password' => bcrypt('x'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        Sanctum::actingAs($user);

        return $user;
    }

    private function mountain(): int
    {
        return DB::table('mountains')->insertGetId(['name' => 'Gede', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function trail(int $mountainId): int
    {
        return DB::table('trails')->insertGetId(['mountain_id' => $mountainId, 'name' => 'Putri', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_non_staff_cannot_write(): void
    {
        $this->actAs('user');
        $this->postJson('/api/mountains', ['name' => 'X'])->assertStatus(403);
        $this->postJson('/api/guides', ['name' => 'X', 'mountain_id' => 1])->assertStatus(403);
    }

    public function test_guests_get_401(): void
    {
        $this->postJson('/api/trails', [])->assertStatus(401);
        $this->deleteJson('/api/trails/1')->assertStatus(401);
    }

    public function test_trail_crud_and_cascade_delete(): void
    {
        $this->actAs('admin');
        $m = $this->mountain();

        $id = $this->postJson('/api/trails', ['mountain_id' => $m, 'name' => 'Cibodas'])->assertCreated()->json('id');
        $this->putJson("/api/trails/$id", ['name' => 'Cibodas 2', 'status' => 'tutup'])->assertOk()->assertJsonPath('name', 'Cibodas 2');
        $this->patchJson("/api/trails/$id", ['difficulty' => 'sedang'])->assertOk()->assertJsonPath('difficulty', 'sedang');
        $this->putJson("/api/trails/$id", ['status' => 'rusak'])->assertStatus(422);

        DB::table('trail_points')->insert(['trail_id' => $id, 'name' => 'Pos 1']);
        $this->postJson('/api/trail-conditions', ['trail_id' => $id, 'severity' => 'waspada', 'description' => 'licin'])->assertCreated();

        $this->deleteJson("/api/trails/$id")->assertOk();
        $this->assertSame(0, DB::table('trail_points')->where('trail_id', $id)->count());
        $this->assertSame(0, DB::table('trail_conditions')->where('trail_id', $id)->count());
        $this->deleteJson("/api/trails/$id")->assertStatus(404);
    }

    public function test_trail_with_booking_is_rejected_409(): void
    {
        $this->actAs('officer');
        $t = $this->trail($this->mountain());
        DB::table('bookings')->insert(['trail_id' => $t, 'created_at' => now(), 'updated_at' => now()]);
        $this->deleteJson("/api/trails/$t")->assertStatus(409);
    }

    public function test_guides_crud(): void
    {
        $this->actAs('admin');
        $m = $this->mountain();
        $id = $this->postJson('/api/guides', ['mountain_id' => $m, 'name' => 'Asep', 'type' => 'porter'])->assertCreated()->json('id');
        $this->patchJson("/api/guides/$id", ['status' => 'nonaktif'])->assertOk()->assertJsonPath('status', 'nonaktif');
        $this->getJson('/api/guides')->assertOk()->assertJsonCount(1);
        $this->deleteJson("/api/guides/$id")->assertOk();
    }

    public function test_trail_conditions_crud_and_public_get(): void
    {
        $this->actAs('admin');
        $t = $this->trail($this->mountain());
        $id = $this->postJson('/api/trail-conditions', ['trail_id' => $t, 'severity' => 'bahaya'])->assertCreated()->json('id');
        $this->putJson("/api/trail-conditions/$id", ['active' => false])->assertOk();
        $this->postJson('/api/trail-conditions', ['trail_id' => $t, 'severity' => 'x'])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/trail-conditions?trail_id=$t")->assertOk()->assertJsonPath('0.trail_name', 'Putri');
        $this->getJson("/api/trail-conditions/$id")->assertOk();
    }

    public function test_other_admin_resources(): void
    {
        $this->actAs('admin');
        $m = $this->mountain();
        $this->postJson('/api/announcements', ['title' => 'Hi', 'content' => 'x'])->assertCreated();
        $this->postJson('/api/tariff-components', ['name' => 'Karcis', 'amount' => 15000])->assertCreated();
        $this->postJson('/api/tariff-rules', ['name' => 'WNI', 'amount' => 15000])->assertCreated();
        $this->postJson('/api/trail-closures', ['mountain_id' => $m, 'start_date' => '2026-01-01', 'end_date' => '2026-01-05', 'reason' => 'x'])->assertCreated();
        $this->postJson('/api/blacklist', ['id_number' => '1', 'name' => 'A', 'reason' => 'x', 'start_date' => '2026-01-01'])->assertCreated();
        $this->postJson('/api/incidents', ['title' => 'Jatuh'])->assertCreated();
        $this->deleteJson("/api/mountains/$m")->assertOk();
    }

    public function test_booking_response_and_tariff(): void
    {
        $user = $this->actAs('user');
        DB::table('tariff_components')->insert(['name' => 'Karcis', 'amount' => 15000, 'created_at' => now(), 'updated_at' => now()]);

        $this->postJson('/api/tariffs/calculate', ['days' => 2, 'hikers' => 3])
            ->assertOk()->assertJsonCount(1, 'lineItems')->assertJsonPath('total', 90000);

        $res = $this->postJson('/api/bookings', ['group_size' => 2, 'duration_days' => 2, 'total_amount' => 1, 'payment_method' => 'QRIS'])->assertCreated();
        foreach (['amount', 'total_price', 'total_tagihan', 'payment.amount'] as $k) {
            $res->assertJsonPath($k, 60000);
        }
        $res->assertJsonPath('payment_method', 'QRIS')->assertJsonPath('payment.method', 'QRIS');
        $this->assertNotEmpty($res->json('transaction_code'));
        $this->assertNotEmpty($res->json('qris_code'));
        $res->assertJsonPath('total_amount', 60000)->assertJsonPath('grand_total', 60000);
        $this->assertNotEmpty($res->json('booking_code'));
        $this->assertSame($res->json('booking_code'), $res->json('code'));
        $this->assertMatchesRegularExpression('/^\d{16}$/', $res->json('virtual_account'));
        $this->assertSame($res->json('virtual_account'), $res->json('va_number'));

        $id = $res->json('id');
        $this->getJson("/api/bookings/$id")->assertOk()->assertJsonPath('total', 60000);
        $this->postJson("/api/bookings/$id/pay")->assertOk()->assertJsonPath('data.payment_status', 'paid')->assertJsonPath('data.total_amount', 60000);
    }

    public function test_reports_summary_and_csv(): void
    {
        $this->actAs('admin');
        $m = $this->mountain();
        DB::table('bookings')->insert([
            ['booking_code' => '=EVIL', 'mountain_id' => $m, 'hiking_date' => '2026-03-02', 'group_size' => 3, 'total_amount' => 45000, 'status' => 'paid', 'payment_status' => 'paid', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->getJson('/api/reports/summary')->assertOk()->assertJsonPath('total_bookings', 1)->assertJsonPath('total_revenue', 45000);
        foreach (['/api/reports/export', '/api/reports/export.csv'] as $url) {
            $res = $this->get($url . '?from=2026-01-01');
            $res->assertOk();
            $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
            $body = $res->streamedContent();
            $this->assertStringStartsWith('booking_code,', $body);
            $this->assertStringContainsString("'=EVIL", $body);
        }
    }

    public function test_health_declaration_queue(): void
    {
        $this->actAs('officer');
        $b = DB::table('bookings')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/health-declarations', ['booking_id' => $b, 'body_temperature' => 36.5])->assertCreated();
        $this->getJson('/api/health-declarations/queue')->assertOk()->assertJsonCount(1);
        $id = DB::table('health_declarations')->value('id');
        $this->patchJson("/api/health-declarations/$id/review", ['status' => 'approved'])->assertOk();
        $this->getJson('/api/health-declarations/queue')->assertOk()->assertJsonCount(0);
    }

    public function test_home_mountain_cards(): void
    {
        $m = $this->mountain();
        $t = $this->trail($m);
        DB::table('trail_conditions')->insert(['trail_id' => $t, 'severity' => 'bahaya', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson('/api/mountains')->assertOk()
            ->assertJsonPath('0.trail_count', 1)->assertJsonPath('0.condition_severity', 'bahaya')->assertJsonPath('0.is_closed', false);
        $this->getJson("/api/mountains/$m")->assertOk()->assertJsonPath('open_trail_count', 1);
    }

    public function test_summary_always_has_readiness_distribution(): void
    {
        $this->actAs('admin');
        $this->getJson('/api/reports/summary')->assertOk()
            ->assertJsonPath('readiness_distribution', ['HIJAU' => 0, 'KUNING' => 0, 'MERAH' => 0]);

        $a = DB::table('bookings')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        $b = DB::table('bookings')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        DB::table('bookings')->insert(['status' => 'cancelled', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bookings')->insert(['created_at' => now(), 'updated_at' => now()]);
        DB::table('health_declarations')->insert([
            ['booking_id' => $a, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()],
            ['booking_id' => $b, 'status' => 'rejected', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->getJson('/api/reports/summary')->assertOk()
            ->assertJsonPath('readiness_distribution', ['HIJAU' => 1, 'KUNING' => 1, 'MERAH' => 1]);
    }
}
