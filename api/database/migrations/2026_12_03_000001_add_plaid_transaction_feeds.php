<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plaid_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('item_id')->collation('utf8mb4_bin')->unique();
            $table->text('access_token');
            $table->text('cursor')->nullable();
            $table->string('status')->default('pending');
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->foreignId('plaid_connection_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('plaid_account_id')->nullable()->collation('utf8mb4_bin');
            $table->unique(['plaid_connection_id', 'plaid_account_id']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('plaid_connection_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('plaid_transaction_id')->nullable()->collation('utf8mb4_bin');
            $table->string('bank_feed_state')->nullable();
            $table->unique(['plaid_connection_id', 'plaid_transaction_id']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['plaid_connection_id']);
            $table->dropUnique(['plaid_connection_id', 'plaid_transaction_id']);
            $table->dropColumn(['plaid_connection_id', 'plaid_transaction_id', 'bank_feed_state']);
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->dropForeign(['plaid_connection_id']);
            $table->dropUnique(['plaid_connection_id', 'plaid_account_id']);
            $table->dropColumn(['plaid_connection_id', 'plaid_account_id']);
        });

        Schema::dropIfExists('plaid_connections');
    }
};
