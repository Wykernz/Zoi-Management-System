<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete();

            $table->string('method', 20)->default('pickup');
            $table->string('recipient_name', 150)->nullable();
            $table->string('recipient_phone', 30)->nullable();
            $table->text('delivery_address')->nullable();

            $table->date('scheduled_date')->index();
            $table->time('scheduled_time')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();

            $table->string('status', 30)->default('awaiting_fulfillment')->index();
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->text('remarks')->nullable();

            $table->timestamps();

            $table->index(['assigned_to', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};
