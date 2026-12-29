<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_orders_status_created');
            $table->index(['status', 'payment_status'], 'idx_orders_status_payment');
            $table->index(['deleted_at', 'updated_at'], 'idx_orders_deleted_updated');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->index('order_id', 'idx_order_items_order_id');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->index(['product_id', 'sort_order'], 'idx_product_variants_product_sort');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->index(['deleted_at', 'expense_date'], 'idx_expenses_deleted_date');
        });

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->index(['deleted_at', 'current_stock', 'reorder_level'], 'idx_inventory_low_stock');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropIndex('idx_inventory_low_stock');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex('idx_expenses_deleted_date');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropIndex('idx_product_variants_product_sort');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('idx_order_items_order_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('idx_orders_deleted_updated');
            $table->dropIndex('idx_orders_status_payment');
            $table->dropIndex('idx_orders_status_created');
        });
    }
};
