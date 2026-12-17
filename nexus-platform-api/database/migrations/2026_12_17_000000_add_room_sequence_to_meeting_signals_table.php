<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meeting_signals', function (Blueprint $table): void {
            $table->unsignedBigInteger('room_sequence')->default(0)->after('meeting_room_id');
        });

        $sequences = [];

        DB::table('meeting_signals')
            ->select(['id', 'meeting_room_id'])
            ->orderBy('id')
            ->chunkById(500, function ($signals) use (&$sequences): void {
                foreach ($signals as $signal) {
                    $roomId = (int) $signal->meeting_room_id;
                    $next = ($sequences[$roomId] ?? 0) + 1;
                    $sequences[$roomId] = $next;

                    DB::table('meeting_signals')
                        ->where('id', $signal->id)
                        ->update(['room_sequence' => $next]);
                }
            });

        Schema::table('meeting_signals', function (Blueprint $table): void {
            $table->unique(
                ['meeting_room_id', 'room_sequence'],
                'meeting_signals_room_sequence_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('meeting_signals', function (Blueprint $table): void {
            $table->dropUnique('meeting_signals_room_sequence_unique');
            $table->dropColumn('room_sequence');
        });
    }
};
