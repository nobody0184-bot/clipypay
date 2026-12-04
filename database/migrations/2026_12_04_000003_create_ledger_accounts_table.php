<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('account_key', 191)->unique();
            $table->foreignId('merchant_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('chain_id');
            $table->string('token_contract', 42);
            $table->unsignedTinyInteger('token_decimals');
            $table->string('bucket', 20);
            $table->string('normal_side', 6);
            $table->string('balance_atomic', 80)->default('0');
            $table->timestamps();

            $table->unique(
                ['merchant_id', 'chain_id', 'token_contract', 'token_decimals', 'bucket'],
                'ledger_accounts_merchant_asset_bucket_unique',
            );
            $table->index(
                ['chain_id', 'token_contract', 'token_decimals', 'bucket'],
                'ledger_accounts_asset_bucket_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_accounts');
    }
};
