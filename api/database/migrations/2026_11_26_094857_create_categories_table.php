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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->enum('kind', ['income', 'expense', 'excluded']);
            $table->unsignedTinyInteger('deductible_percentage')->default(0);
            $table->string('account_code', 10)->nullable();
            $table->enum('created_by', ['system', 'user', 'ai'])->default('system');
            $table->boolean('is_reviewed')->default(true);
            $table->boolean('is_active')->default(true);
            $table->index(['user_id', 'name']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
