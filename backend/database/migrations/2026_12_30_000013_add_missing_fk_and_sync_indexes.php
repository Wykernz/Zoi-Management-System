<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('customer_id', 'idx_orders_customer_id');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->index(['order_id', 'updated_at'], 'idx_order_items_order_updated');
        });

        Schema::table('order_fulfillment_steps', function (Blueprint $table) {
            $table->index(['order_id', 'sort_order'], 'idx_order_steps_order_sort');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index(['order_id', 'updated_at'], 'idx_payments_order_updated');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('idx_payments_order_updated');
        });

        Schema::table('order_fulfillment_steps', function (Blueprint $table) {
            $table->dropIndex('idx_order_steps_order_sort');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('idx_order_items_order_updated');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('idx_orders_customer_id');
        });
    }
};
