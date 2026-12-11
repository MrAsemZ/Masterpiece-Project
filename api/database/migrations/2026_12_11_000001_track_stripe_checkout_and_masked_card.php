<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stripe_customers', function (Blueprint $table) {
            $table->unique('user_id');
            $table->string('checkout_session_id')->nullable()->unique();
        });
        Schema::table('stripe_subscriptions', function (Blueprint $table) {
            $table->string('card_brand')->nullable();
            $table->char('card_last_four', 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stripe_subscriptions', function (Blueprint $table) {
            $table->dropColumn(['card_brand', 'card_last_four']);
        });
        Schema::table('stripe_customers', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
            $table->dropColumn('checkout_session_id');
        });
    }
};
