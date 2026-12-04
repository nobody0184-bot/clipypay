<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_request_addresses')) {
            Schema::create('payment_request_addresses', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payment_request_id');
                $table->unsignedBigInteger('merchant_id');
                $table->unsignedBigInteger('wallet_id')->nullable();
                $table->string('network', 32);
                $table->unsignedInteger('chain_id');
                $table->string('token_contract', 42);
                $table->string('public_address', 42)->nullable();
                $table->string('provider_reference', 191)->nullable();
                $table->string('allocation_status', 20);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payment_request_address_events')) {
            Schema::create('payment_request_address_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payment_request_address_id');
                $table->unsignedBigInteger('payment_request_id');
                $table->unsignedBigInteger('merchant_id');
                $table->string('event_type', 40);
                $table->string('from_status', 20)->nullable();
                $table->string('to_status', 20);
                $table->string('actor_type', 20);
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->json('details')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        $this->addForeignKey('payment_request_addresses', 'payment_request_id', 'payment_requests', 'pra_request_fk');
        $this->addForeignKey('payment_request_addresses', 'merchant_id', 'merchants', 'pra_merchant_fk');
        $this->addForeignKey('payment_request_addresses', 'wallet_id', 'wallets', 'pra_wallet_fk');
        $this->addForeignKey('payment_request_address_events', 'payment_request_address_id', 'payment_request_addresses', 'prae_address_fk');
        $this->addForeignKey('payment_request_address_events', 'payment_request_id', 'payment_requests', 'prae_request_fk');
        $this->addForeignKey('payment_request_address_events', 'merchant_id', 'merchants', 'prae_merchant_fk');

        $this->addIndex('payment_request_addresses', ['payment_request_id'], 'pra_request_unique', true);
        $this->addIndex('payment_request_addresses', ['wallet_id'], 'pra_wallet_unique', true);
        $this->addIndex('payment_request_addresses', ['provider_reference'], 'pra_provider_reference_unique', true);
        $this->addIndex(
            'payment_request_addresses',
            ['network', 'chain_id', 'token_contract', 'public_address'],
            'pra_asset_address_unique',
            true,
        );
        $this->addIndex(
            'payment_request_addresses',
            ['merchant_id', 'allocation_status', 'created_at'],
            'pra_merchant_status_idx',
        );
        $this->addIndex(
            'payment_request_address_events',
            ['payment_request_id', 'created_at'],
            'prae_request_created_idx',
        );
        $this->addIndex(
            'payment_request_address_events',
            ['merchant_id', 'created_at'],
            'prae_merchant_created_idx',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_request_address_events');
        Schema::dropIfExists('payment_request_addresses');
    }

    private function addForeignKey(string $tableName, string $column, string $foreignTable, string $name): void
    {
        foreach (Schema::getForeignKeys($tableName) as $foreignKey) {
            if ($foreignKey['columns'] === [$column] && $foreignKey['foreign_table'] === $foreignTable) {
                return;
            }
        }

        Schema::table($tableName, function (Blueprint $table) use ($column, $foreignTable, $name): void {
            $table->foreign($column, $name)
                ->references('id')
                ->on($foreignTable)
                ->restrictOnDelete();
        });
    }

    private function addIndex(string $tableName, array $columns, string $name, bool $unique = false): void
    {
        foreach (Schema::getIndexes($tableName) as $index) {
            if ($index['columns'] === $columns && $index['unique'] === $unique) {
                return;
            }
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $name, $unique): void {
            if ($unique) {
                $table->unique($columns, $name);

                return;
            }

            $table->index($columns, $name);
        });
    }
};
