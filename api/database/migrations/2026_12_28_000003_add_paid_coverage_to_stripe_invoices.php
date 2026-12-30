<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stripe_invoices', function (Blueprint $table) {
            $table->dateTime('coverage_start')->nullable();
            $table->dateTime('coverage_end')->nullable();
            $table->index(['user_id', 'status', 'coverage_end']);
        });
    }

    public function down(): void
    {
        Schema::table('stripe_invoices', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status', 'coverage_end']);
            $table->dropColumn(['coverage_start', 'coverage_end']);
        });
    }
};
