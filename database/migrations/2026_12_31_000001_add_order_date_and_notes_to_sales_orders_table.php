<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Session 8: sales orders get an explicit order date (until now the
 * seeder's created_at doubled as the order date) plus free-text notes,
 * mirroring the session 6 purchase_orders migration. Existing rows are
 * backfilled from created_at so seeded SOs keep their dates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->date('order_date')->nullable()->after('customer_id');
            $table->text('notes')->nullable()->after('total');
        });

        // date() works the same in MySQL and SQLite.
        DB::statement('UPDATE sales_orders SET order_date = date(created_at) WHERE order_date IS NULL');
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumn(['order_date', 'notes']);
        });
    }
};
