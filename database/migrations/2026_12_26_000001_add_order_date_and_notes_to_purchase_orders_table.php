<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Session 6: purchase orders get an explicit order date (until now the
 * seeder's created_at doubled as the order date) plus free-text notes.
 * Existing rows are backfilled from created_at so seeded POs keep the
 * dates they were seeded with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->date('order_date')->nullable()->after('supplier_id');
            $table->text('notes')->nullable()->after('total');
        });

        // date() works the same in MySQL and SQLite.
        DB::statement('UPDATE purchase_orders SET order_date = date(created_at) WHERE order_date IS NULL');
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['order_date', 'notes']);
        });
    }
};
