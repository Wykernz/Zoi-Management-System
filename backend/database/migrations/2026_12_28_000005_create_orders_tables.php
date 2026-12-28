<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('order_reference', 30)->unique();
            $table->foreignUuid('customer_id')->constrained('customers');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('fulfillment_type', 20)->default('pickup');
            $table->date('requested_date')->index();
            $table->time('requested_time')->nullable();

            $table->string('status', 30)->default('pending')->index();
            $table->string('payment_status', 30)->default('unpaid')->index();
            $table->string('fulfillment_status', 30)->default('pending')->index();

            $table->decimal('subtotal_amount', 12, 2)->default(0.00);
            $table->decimal('discount_amount', 12, 2)->default(0.00);
            $table->string('discount_reason')->nullable();
            $table->decimal('delivery_fee', 12, 2)->default(0.00);
            $table->decimal('total_amount', 12, 2)->default(0.00);
            $table->decimal('amount_paid', 12, 2)->default(0.00);

            $table->text('special_instructions')->nullable();
            $table->string('recipient_name', 150)->nullable();
            $table->string('recipient_phone', 30)->nullable();
            $table->text('delivery_address')->nullable();

            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('created_at');
            $table->index('updated_at');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignUuid('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignUuid('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();

            $table->string('product_name_snapshot', 150);
            $table->string('variant_name_snapshot', 100);
            $table->decimal('unit_price', 12, 2);

            $table->unsignedInteger('quantity');
            $table->decimal('line_total', 12, 2);
            $table->text('special_instructions')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('updated_at');
        });

        Schema::create('order_fulfillment_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('step_key', 64);
            $table->string('label', 120);
            $table->unsignedTinyInteger('sort_order');
            $table->boolean('is_completed')->default(false);
            $table->foreignUuid('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['order_id', 'step_key']);
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_fulfillment_steps');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
