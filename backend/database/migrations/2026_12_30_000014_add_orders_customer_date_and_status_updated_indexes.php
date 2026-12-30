<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['customer_id', 'requested_date'], 'idx_orders_customer_req_date');
            $table->index(['status', 'updated_at'], 'idx_orders_status_updated');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('idx_orders_status_updated');
            $table->dropIndex('idx_orders_customer_req_date');
        });
    }
};
