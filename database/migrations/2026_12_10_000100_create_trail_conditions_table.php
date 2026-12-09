<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('trail_conditions')) {
            Schema::create('trail_conditions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('trail_id');
                $table->string('condition_type')->default('normal'); // normal | licin | longsor | berkabut | pohon_tumbang | lainnya
                $table->string('severity')->default('normal');      // normal | waspada | bahaya
                $table->text('description')->nullable();
                $table->string('reported_by')->nullable();
                $table->timestamp('reported_at')->nullable();
                $table->date('valid_until')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->index(['trail_id', 'active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trail_conditions');
    }
};
