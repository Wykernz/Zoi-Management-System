<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('category', 80)->nullable()->index()->after('slug');
            $table->decimal('cost_price', 12, 2)->nullable()->after('description');

            $table->index(['category', 'is_archived'], 'products_category_archived_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index(['status', 'requested_date'], 'orders_status_requested_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_status_requested_date_idx');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_category_archived_idx');
            $table->dropIndex(['category']);
            $table->dropColumn(['category', 'cost_price']);
        });
    }
};
