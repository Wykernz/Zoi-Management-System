<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fulfillment_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('checked_by')->constrained('users')->restrictOnDelete();

            $table->unsignedInteger('quantity_verified')->default(0);
            $table->unsignedInteger('quantity_missing')->default(0);
            $table->unsignedInteger('quantity_damaged')->default(0);
            $table->unsignedInteger('quantity_rejected')->default(0);

            $table->string('check_status', 30)->index();
            $table->boolean('is_exception')->default(false);
            $table->foreignId('exception_approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('exception_reason')->nullable();
            $table->text('remarks')->nullable();

            $table->timestamp('checked_at')->useCurrent()->index();
            $table->timestamps();

            $table->index(['order_id', 'order_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fulfillment_checks');
    }
};
