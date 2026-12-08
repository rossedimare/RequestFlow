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
        Schema::table('service_requests', function (Blueprint $table) {
            $table->decimal('amount_usd', 15, 2)->nullable();
            $table->char('target_currency', 3)->nullable();
            $table->decimal('converted_amount', 18, 2)->nullable();
            $table->date('exchange_rate_date')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropColumn([
                'amount_usd',
                'target_currency',
                'converted_amount',
                'exchange_rate_date',
            ]);
        });
    }
};
