<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 191)->unique();
            $table->string('source_type', 32);
            $table->string('source_reference', 191);
            $table->string('entry_type', 40);
            $table->foreignId('merchant_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('chain_id');
            $table->string('token_contract', 42);
            $table->unsignedTinyInteger('token_decimals');
            $table->string('amount_atomic', 78);
            $table->unsignedInteger('source_chain_id')->nullable();
            $table->string('source_tx_hash', 66)->nullable();
            $table->unsignedBigInteger('source_log_index')->nullable();
            $table->unsignedInteger('source_generation')->default(0);
            $table->foreignId('reversal_of_id')->nullable()
                ->constrained('ledger_journal_entries')
                ->restrictOnDelete();
            $table->string('actor_type', 20)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('description', 255);
            $table->json('metadata')->nullable();
            $table->timestamp('posted_at');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['source_chain_id', 'source_tx_hash', 'source_log_index', 'entry_type', 'source_generation'],
                'ledger_entries_source_event_type_unique',
            );
            $table->unique('reversal_of_id', 'ledger_entries_single_reversal_unique');
            $table->index(['merchant_id', 'entry_type', 'posted_at']);
            $table->index(['chain_id', 'token_contract', 'posted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_journal_entries');
    }
};
