<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'role')) {
                    $table->string('role')->default('user')->after('email');
                }
                if (!Schema::hasColumn('users', 'phone')) {
                    $table->string('phone')->nullable()->after('role');
                }
                if (!Schema::hasColumn('users', 'id_number')) {
                    $table->string('id_number')->nullable()->after('phone');
                }
            });
        }

        if (!Schema::hasTable('mountains')) {
            Schema::create('mountains', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('location')->nullable();
                $table->integer('elevation_mdpl')->nullable();
                $table->text('description')->nullable();
                $table->string('status')->default('buka');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('trails')) {
            Schema::create('trails', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('mountain_id');
                $table->string('name');
                $table->string('difficulty')->nullable();
                $table->integer('daily_quota')->default(50);
                $table->string('status')->default('buka');
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('trail_points')) {
            Schema::create('trail_points', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('trail_id');
                $table->string('name');
                $table->string('type')->default('pos');
                $table->integer('elevation_mdpl')->nullable();
                $table->integer('order_no')->default(1);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('quotas')) {
            Schema::create('quotas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('trail_id');
                $table->date('date');
                $table->integer('total_quota')->default(50);
                $table->integer('remaining_quota')->default(50);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tariff_rules')) {
            Schema::create('tariff_rules', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('visitor_type')->default('wni');
                $table->string('day_type')->default('weekday');
                $table->decimal('amount', 12, 2)->default(15000);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tariff_components')) {
            Schema::create('tariff_components', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('unit')->default('per_orang_per_hari');
                $table->decimal('amount', 12, 2)->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('bookings')) {
            Schema::create('bookings', function (Blueprint $table) {
                $table->id();
                $table->string('booking_code')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('mountain_id')->nullable();
                $table->unsignedBigInteger('trail_id')->nullable();
                $table->date('hiking_date')->nullable();
                $table->integer('duration_days')->default(1);
                $table->integer('group_size')->default(1);
                $table->decimal('total_amount', 12, 2)->default(0);
                $table->string('status')->default('pending_payment');
                $table->string('payment_status')->default('unpaid');
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('checkins')) {
            Schema::create('checkins', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id');
                $table->string('status')->default('checked_in');
                $table->timestamp('checkin_at')->nullable();
                $table->timestamp('checkout_at')->nullable();
                $table->string('officer_name')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('announcements')) {
            Schema::create('announcements', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->text('content');
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('reviews')) {
            Schema::create('reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('mountain_id')->nullable();
                $table->integer('rating')->default(5);
                $table->text('comment')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('incidents')) {
            Schema::create('incidents', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id')->nullable();
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('status')->default('open');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('incidents');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('checkins');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('tariff_components');
        Schema::dropIfExists('tariff_rules');
        Schema::dropIfExists('quotas');
        Schema::dropIfExists('trail_points');
        Schema::dropIfExists('trails');
        Schema::dropIfExists('mountains');
    }
};