<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('trail_closures')) {
            Schema::create('trail_closures', function (Blueprint $table) {
                $table->id();
                $table->integer('mountain_id');
                $table->integer('trail_id')->nullable();
                $table->string('closure_type')->default('penuh');
                $table->date('start_date');
                $table->date('end_date');
                $table->text('reason');
                $table->boolean('active')->default(true);
                $table->string('created_by')->nullable();
            });
        }

        if (!Schema::hasTable('guides')) {
            Schema::create('guides', function (Blueprint $table) {
                $table->id();
                $table->integer('mountain_id');
                $table->string('name');
                $table->enum('type', ['guide', 'porter'])->default('guide');
                $table->string('license_no')->nullable();
                $table->date('cert_expiry')->nullable();
                $table->string('phone')->nullable();
                $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            });
        }

        if (!Schema::hasTable('blacklist')) {
            Schema::create('blacklist', function (Blueprint $table) {
                $table->id();
                $table->string('id_number');
                $table->string('name');
                $table->text('reason');
                $table->string('violation_type')->default('lainnya');
                $table->boolean('active')->default(true);
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->string('created_by')->nullable();
            });
        }

        if (!Schema::hasTable('trash_declarations')) {
            Schema::create('trash_declarations', function (Blueprint $table) {
                $table->id();
                $table->integer('booking_id');
                $table->json('items');
                $table->integer('total_items_up')->default(0);
                $table->integer('total_items_down')->default(0);
                $table->boolean('declared_willing')->default(true);
                $table->string('eco_status')->default('Checklist selesai');
                $table->decimal('weight_down_kg', 6, 2)->nullable();
                $table->string('inspector_name')->nullable();
                $table->datetime('inspected_at')->nullable();
                $table->text('discrepancy_note')->nullable();
                $table->boolean('violation_recorded')->default(false);
                $table->datetime('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->id();
                $table->integer('user_id')->nullable();
                $table->string('title');
                $table->text('message');
                $table->string('category')->default('jadwal');
                $table->boolean('read')->default(false);
                $table->datetime('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->id();
                $table->integer('actor_id');
                $table->string('actor_name');
                $table->string('actor_role');
                $table->string('action');
                $table->string('target_type');
                $table->string('target_id');
                $table->text('detail');
                $table->datetime('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table) {
                $table->id();
                $table->integer('booking_window_days')->default(60);
                $table->integer('payment_expiry_minutes')->default(60);
                $table->integer('min_group_size')->default(2);
                $table->integer('max_group_size')->default(10);
                $table->integer('max_duration_days')->default(14);
                $table->integer('default_guide_ratio')->default(5);
                $table->integer('health_doc_validity_days')->default(7);
                $table->boolean('ecotrack_mandatory')->default(true);
                $table->boolean('allow_user_reschedule')->default(true);
                $table->integer('reschedule_cutoff_days')->default(2);
                $table->datetime('updated_at')->useCurrent();
            });
        }
    }

    public function down(): void {}
};