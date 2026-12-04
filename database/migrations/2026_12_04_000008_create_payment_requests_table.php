<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->string('public_reference', 40)->unique('payment_requests_public_reference_unique');
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->string('network', 32);
            $table->string('asset_symbol', 16);
            $table->unsignedInteger('chain_id');
            $table->string('token_contract', 42);
            $table->unsignedTinyInteger('token_decimals');
            $table->string('amount_atomic', 78);
            $table->string('amount_display', 100);
            $table->string('amount_received_atomic', 78)->default('0');
            $table->string('status', 20);
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->string('client_reference', 191)->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['merchant_id', 'client_reference'],
                'payment_requests_merchant_client_unique',
            );
            $table->index(['merchant_id', 'status', 'created_at'], 'payment_requests_merchant_status_idx');
            $table->index(['status', 'expires_at'], 'payment_requests_status_expiry_idx');
            $table->index(['chain_id', 'token_contract', 'status'], 'payment_requests_asset_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_requests');
    }
};
