<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_room_sessions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('meeting_room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Only a hash of the short-lived room token is stored at rest.
            $table->char('token_hash', 64)->unique();
            $table->timestamp('joined_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('expires_at');
            $table->timestamp('left_at')->nullable();
            $table->string('ended_reason', 40)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['meeting_room_id', 'user_id', 'left_at']);
            $table->index(['meeting_room_id', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_room_sessions');
    }
};
