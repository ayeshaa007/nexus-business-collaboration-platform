<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('wallet_transaction_id')->constrained()->cascadeOnDelete();
            $table->string('account_type', 20);
            // wallet:{id}, escrow:{id}, system:deposits, system:withdrawals
            $table->string('account_key', 80);
            $table->string('direction', 10);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamps();

            $table->index(['account_type', 'account_key']);
            $table->index('wallet_transaction_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
