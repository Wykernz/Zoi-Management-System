<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();

            $table->string('status', 30)->default('queued')->index();
            $table->unsignedInteger('quantity_required');
            $table->unsignedInteger('quantity_started')->default(0);
            $table->unsignedInteger('quantity_completed')->default(0);
            $table->unsignedInteger('quantity_rejected')->default(0);

            $table->date('due_date')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('remarks')->nullable();

            $table->timestamps();

            $table->index(['assigned_to', 'status']);
        });

        Schema::create('production_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_task_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();

            $table->string('previous_status', 30);
            $table->string('new_status', 30);
            $table->unsignedInteger('quantity_started_delta')->default(0);
            $table->unsignedInteger('quantity_completed_delta')->default(0);
            $table->unsignedInteger('quantity_rejected_delta')->default(0);
            $table->text('remarks')->nullable();

            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_updates');
        Schema::dropIfExists('production_tasks');
    }
};
