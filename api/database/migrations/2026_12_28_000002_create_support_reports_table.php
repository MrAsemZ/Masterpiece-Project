<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('request_key');
            $table->string('reply_email');
            $table->string('page', 64);
            $table->string('attempted_action', 200)->nullable();
            $table->text('description');
            $table->json('context');
            $table->string('status', 16)->default('new');
            $table->timestamps();

            $table->unique(['user_id', 'request_key']);
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_reports');
    }
};
