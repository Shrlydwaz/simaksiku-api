<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('health_declarations')) {
            Schema::create('health_declarations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('status')->default('pending'); // pending | approved | rejected
                $table->decimal('body_temperature', 4, 1)->nullable();
                $table->string('blood_pressure')->nullable();
                $table->text('conditions')->nullable();
                $table->string('document_url')->nullable();
                $table->text('notes')->nullable();
                $table->string('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'created_at']);
                $table->index('booking_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('health_declarations');
    }
};
