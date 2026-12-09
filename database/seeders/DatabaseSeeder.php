<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (Schema::hasTable('users')) {
            $userData = [
                'name' => 'Pendaki SimaksiKu',
                'password' => Hash::make('password123'),
                'updated_at' => now(),
                'created_at' => now(),
            ];
            if (Schema::hasColumn('users', 'role')) {
                $userData['role'] = 'user';
            }
            if (Schema::hasColumn('users', 'phone')) {
                $userData['phone'] = '081234567890';
            }
            if (Schema::hasColumn('users', 'id_number')) {
                $userData['id_number'] = '3201010101010001';
            }

            DB::table('users')->updateOrInsert(
                ['email' => 'pendaki@simaksiku.test'],
                $userData
            );
        }

        $this->seedAdmin();

        $mountains = [
            [
                'name' => 'Gunung Gede',
                'location' => 'Cianjur & Sukabumi, Jawa Barat',
                'elevation_mdpl' => 2958,
                'description' => 'Jalur pendakian populer di kawasan TNGGP dengan hutan pegunungan dan alun-alun Suryakencana.',
                'status' => 'buka',
            ],
            [
                'name' => 'Gunung Prau',
                'location' => 'Wonosobo & Banjarnegara, Jawa Tengah',
                'elevation_mdpl' => 2565,
                'description' => 'Destinasi favorit untuk sunrise dan padang savana bukit teletubbies di dataran tinggi Dieng.',
                'status' => 'buka',
            ],
        ];

        $mountainIds = [];
        if (Schema::hasTable('mountains')) {
            foreach ($mountains as $m) {
                $row = $m;
                if (Schema::hasColumn('mountains', 'created_at')) {
                    $row['created_at'] = now();
                }
                if (Schema::hasColumn('mountains', 'updated_at')) {
                    $row['updated_at'] = now();
                }

                DB::table('mountains')->updateOrInsert(
                    ['name' => $m['name']],
                    $row
                );

                $found = DB::table('mountains')->where('name', $m['name'])->first();
                if ($found) {
                    $mountainIds[$m['name']] = $found->id;
                }
            }
        }

        $trailIds = [];
        if (Schema::hasTable('trails') && !empty($mountainIds)) {
            $trails = [
                [
                    'mountain_id' => $mountainIds['Gunung Gede'] ?? 1,
                    'name' => 'Jalur Cibodas',
                    'difficulty' => 'Menengah',
                    'daily_quota' => 100,
                    'status' => 'buka',
                    'description' => 'Jalur klasik via Cibodas melewati Telaga Biru, Ranca Cantigi, dan Kandang Badak.',
                ],
                [
                    'mountain_id' => $mountainIds['Gunung Prau'] ?? 2,
                    'name' => 'Jalur Patak Banteng',
                    'difficulty' => 'Pemula - Menengah',
                    'daily_quota' => 120,
                    'status' => 'buka',
                    'description' => 'Jalur tercepat menuju puncak dan area camping sunrise.',
                ],
            ];

            foreach ($trails as $t) {
                $row = $t;
                if (Schema::hasColumn('trails', 'created_at')) {
                    $row['created_at'] = now();
                }
                if (Schema::hasColumn('trails', 'updated_at')) {
                    $row['updated_at'] = now();
                }

                DB::table('trails')->updateOrInsert(
                    ['name' => $t['name']],
                    $row
                );

                $foundTrail = DB::table('trails')->where('name', $t['name'])->first();
                if ($foundTrail) {
                    $trailIds[$t['name']] = $foundTrail->id;
                }
            }
        }

        if (Schema::hasTable('trail_points') && !empty($trailIds)) {
            $points = [
                ['trail_id' => $trailIds['Jalur Cibodas'] ?? 1, 'name' => 'Pos 1 Telaga Biru', 'type' => 'pos', 'elevation_mdpl' => 1575, 'order_no' => 1],
                ['trail_id' => $trailIds['Jalur Cibodas'] ?? 1, 'name' => 'Pos 2 Ranca Cantigi', 'type' => 'pos', 'elevation_mdpl' => 1850, 'order_no' => 2],
                ['trail_id' => $trailIds['Jalur Patak Banteng'] ?? 2, 'name' => 'Pos 1 Sikut Dewo', 'type' => 'pos', 'elevation_mdpl' => 2000, 'order_no' => 1],
            ];

            foreach ($points as $p) {
                $row = $p;
                if (Schema::hasColumn('trail_points', 'created_at')) {
                    $row['created_at'] = now();
                }
                if (Schema::hasColumn('trail_points', 'updated_at')) {
                    $row['updated_at'] = now();
                }

                DB::table('trail_points')->updateOrInsert(
                    ['trail_id' => $p['trail_id'], 'name' => $p['name']],
                    $row
                );
            }
        }

        if (Schema::hasTable('quotas') && !empty($trailIds)) {
            $dates = [
                now()->toDateString(),
                now()->addDay()->toDateString(),
                now()->addDays(2)->toDateString(),
            ];

            foreach ($trailIds as $trailId) {
                foreach ($dates as $tgl) {
                    $row = [
                        'total_quota' => 80,
                        'remaining_quota' => 80,
                    ];
                    if (Schema::hasColumn('quotas', 'created_at')) {
                        $row['created_at'] = now();
                    }
                    if (Schema::hasColumn('quotas', 'updated_at')) {
                        $row['updated_at'] = now();
                    }

                    DB::table('quotas')->updateOrInsert(
                        ['trail_id' => $trailId, 'date' => $tgl],
                        $row
                    );
                }
            }
        }

        if (Schema::hasTable('tariff_rules')) {
            $rules = [
                ['name' => 'Tarif Pendaki WNI Hari Kerja', 'visitor_type' => 'wni', 'day_type' => 'weekday', 'amount' => 15000, 'active' => true],
                ['name' => 'Tarif Pendaki WNI Akhir Pekan', 'visitor_type' => 'wni', 'day_type' => 'weekend', 'amount' => 20000, 'active' => true],
            ];
            foreach ($rules as $r) {
                $row = $r;
                if (Schema::hasColumn('tariff_rules', 'created_at')) {
                    $row['created_at'] = now();
                }
                if (Schema::hasColumn('tariff_rules', 'updated_at')) {
                    $row['updated_at'] = now();
                }
                DB::table('tariff_rules')->updateOrInsert(['name' => $r['name']], $row);
            }
        }

        if (Schema::hasTable('tariff_components')) {
            $components = [
                ['name' => 'Karcis Masuk Pendakian', 'unit' => 'per_orang_per_hari', 'amount' => 15000, 'active' => true],
                ['name' => 'Asuransi Pendaki', 'unit' => 'per_orang_per_hari', 'amount' => 5000, 'active' => true],
            ];
            foreach ($components as $c) {
                $row = $c;
                if (Schema::hasColumn('tariff_components', 'created_at')) {
                    $row['created_at'] = now();
                }
                if (Schema::hasColumn('tariff_components', 'updated_at')) {
                    $row['updated_at'] = now();
                }
                DB::table('tariff_components')->updateOrInsert(['name' => $c['name']], $row);
            }
        }

        if (Schema::hasTable('announcements')) {
            $row = [
                'title' => 'Informasi Pendakian Resmi',
                'content' => 'Wajib membawa identitas asli, perlengkapan standar keamanan, dan melakukan registrasi check-in di pos perizinan.',
                'active' => true,
            ];
            if (Schema::hasColumn('announcements', 'created_at')) {
                $row['created_at'] = now();
            }
            if (Schema::hasColumn('announcements', 'updated_at')) {
                $row['updated_at'] = now();
            }
            DB::table('announcements')->updateOrInsert(['title' => $row['title']], $row);
        }
    }

    private function seedAdmin(): void
    {
        $email = config('admin.email');
        $password = config('admin.password');

        if (!Schema::hasTable('users') || !$email || !$password) {
            $this->command?->warn('ADMIN_EMAIL / ADMIN_PASSWORD belum diset, seeder admin dilewati.');
            return;
        }

        $data = [
            'name' => config('admin.name'),
            'password' => Hash::make($password),
            'updated_at' => now(),
            'created_at' => now(),
        ];
        if (Schema::hasColumn('users', 'role')) {
            $data['role'] = 'admin';
        }

        DB::table('users')->updateOrInsert(['email' => $email], $data);
    }
}
