<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->string('owner_type', 20);
            $table->string('owner_reference', 191);
            $table->string('address', 42)->unique();
            $table->string('signer_reference')->nullable()->unique();
            $table->string('network', 32)->default('BSC Testnet');
            $table->unsignedInteger('chain_id')->default(97);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(
                ['merchant_id', 'owner_type', 'owner_reference'],
                'wallets_merchant_owner_unique'
            );
            $table->index(['merchant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
