<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('public_id', 26)->nullable()->after('id');
            $table->string('role', 20)->default('entrepreneur')->after('email');
            $table->string('avatar_url', 2048)->nullable()->after('role');
            $table->text('bio')->nullable()->after('avatar_url');
        });

        // Backfill any pre-existing users with a stable public identifier.
        DB::table('users')
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($users): void {
                foreach ($users as $user) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['public_id' => (string) Str::ulid()]);
                }
            });

        Schema::table('users', function (Blueprint $table) {
            $table->string('public_id', 26)->nullable(false)->change();
            $table->unique('public_id');
            $table->index('role');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['public_id']);
            $table->dropIndex(['role']);
            $table->dropColumn(['public_id', 'role', 'avatar_url', 'bio']);
        });
    }
};
