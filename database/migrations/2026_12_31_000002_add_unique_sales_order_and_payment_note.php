<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Session 10: one invoice per sales order, enforced by the database
 * (the seeded invoices already comply — one per confirmed/completed
 * order), plus an optional note/reference on payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->unique('sales_order_id');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            // The foreign key needs an index: add a plain one before
            // dropping the unique, or MySQL refuses (error 1553).
            $table->index('sales_order_id');
            $table->dropUnique(['sales_order_id']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
