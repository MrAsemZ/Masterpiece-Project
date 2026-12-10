<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->date('transacted_at');
            $table->string('description');
            $table->string('merchant')->nullable();
            $table->bigInteger('amount_cents');
            $table->string('fingerprint', 64)->index();
            $table->unsignedInteger('occurrence_index')->default(0);
            $table->enum('status', ['pending', 'approved'])->default('pending');
            $table->index(['user_id', 'transacted_at']);
            $table->unique(['account_id', 'fingerprint']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
