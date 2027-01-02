<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->foreignId('refund_of_transaction_id')->nullable()->unique()->constrained('transactions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropForeign(['refund_of_transaction_id']);
            $table->dropUnique(['refund_of_transaction_id']);
            $table->dropColumn('refund_of_transaction_id');
        });
    }
};
