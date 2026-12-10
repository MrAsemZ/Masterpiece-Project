<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_digest_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('timezone', 64);
            $table->timestamp('enabled_since')->nullable();
            $table->timestamps();
            $table->index(['enabled', 'timezone', 'id']);
        });

        Schema::create('daily_digest_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('digest_on');
            $table->string('status', 12);
            $table->timestamps();
            $table->unique(['user_id', 'digest_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_digest_deliveries');
        Schema::dropIfExists('daily_digest_preferences');
    }
};
