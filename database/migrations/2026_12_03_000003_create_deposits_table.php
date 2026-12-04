<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('chain_id');
            $table->string('token_contract', 42);
            $table->string('transaction_hash', 66);
            $table->unsignedBigInteger('log_index');
            $table->foreignId('wallet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('merchant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender_address', 42);
            $table->string('recipient_address', 42);
            $table->string('amount_raw', 66);
            $table->unsignedBigInteger('block_number');
            $table->unsignedInteger('confirmations')->default(0);
            $table->string('status', 20)->index();
            $table->text('failure_reason')->nullable();
            $table->json('raw_metadata')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['chain_id', 'transaction_hash', 'log_index'],
                'deposits_chain_transaction_log_unique'
            );
            $table->index(['token_contract', 'status', 'block_number']);
            $table->index(['wallet_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deposits');
    }
};
