<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposit_ledger_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deposit_id')->unique()
                ->constrained('deposits')
                ->restrictOnDelete();
            $table->foreignId('credit_entry_id')->unique()
                ->constrained('ledger_journal_entries')
                ->restrictOnDelete();
            $table->foreignId('reversal_entry_id')->nullable()->unique()
                ->constrained('ledger_journal_entries')
                ->restrictOnDelete();
            $table->unsignedInteger('chain_id');
            $table->string('transaction_hash', 66);
            $table->unsignedBigInteger('log_index');
            $table->unsignedInteger('generation')->default(0);
            $table->string('canonical_block_hash', 66);
            $table->timestamp('credited_at');
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['chain_id', 'transaction_hash', 'log_index'],
                'deposit_ledger_source_event_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deposit_ledger_references');
    }
};
