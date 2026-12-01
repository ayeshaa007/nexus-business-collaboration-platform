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
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            // "direct" today; the column keeps the door open for future group threads.
            $table->string('type', 20)->default('direct');
            // Canonical "minUserId:maxUserId" key that prevents duplicate direct threads.
            // Nullable so group conversations (which have no single pair) can exist later.
            $table->string('direct_key', 64)->nullable()->unique();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
