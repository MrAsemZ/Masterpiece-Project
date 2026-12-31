<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->string('review_resolution', 24)->nullable();
            $table->foreignId('duplicate_of_transaction_id')->nullable()->constrained('transactions')->restrictOnDelete();
            $table->index(['user_id', 'status', 'review_resolution']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'status', 'review_resolution']);
            $table->dropConstrainedForeignId('duplicate_of_transaction_id');
            $table->dropColumn('review_resolution');
        });
    }
};
