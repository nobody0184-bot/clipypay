<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_request_id')
                ->constrained('payment_requests')
                ->restrictOnDelete();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_deposit_id')->nullable()
                ->constrained('deposits')
                ->restrictOnDelete();
            $table->string('event_type', 40);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('actor_type', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('amount_received_atomic', 78)->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique('source_deposit_id', 'payment_request_events_deposit_unique');
            $table->index(['payment_request_id', 'created_at'], 'payment_request_events_request_created_idx');
            $table->index(['merchant_id', 'created_at'], 'payment_request_events_merchant_created_idx');
            $table->index(['event_type', 'created_at'], 'payment_request_events_type_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_request_events');
    }
};
