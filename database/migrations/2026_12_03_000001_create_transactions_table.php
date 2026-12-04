<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->foreignId('merchant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->decimal('amount', 20, 8);
            $table->string('asset')->default('USDT BEP20');
            $table->string('network')->default('BSC Testnet');
            $table->string('status')->default('pending')->index();
            $table->string('tx_hash', 128)->nullable()->unique();
            $table->unsignedSmallInteger('confirmations')->default(0);
            $table->timestamps();

            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
