<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blockchain_scan_cursors', function (Blueprint $table) {
            $table->id();
            $table->string('network', 32);
            $table->unsignedInteger('chain_id');
            $table->string('token_contract', 42);
            $table->unsignedBigInteger('next_block');
            $table->unsignedBigInteger('next_deposit_id')->default(0);
            $table->unsignedBigInteger('last_scanned_block')->nullable();
            $table->timestamp('last_scanned_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['network', 'chain_id', 'token_contract'],
                'blockchain_scan_network_contract_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blockchain_scan_cursors');
    }
};
