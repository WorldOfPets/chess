<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->index(['tournament_id', 'status'], 'games_tournament_id_status_index');
        });

        Schema::table('tournament_pairings', function (Blueprint $table) {
            $table->index(['tournament_id', 'result'], 'tournament_pairings_tournament_id_result_index');
        });

        Schema::table('tournament_participants', function (Blueprint $table) {
            $table->index(['tournament_id', 'status'], 'tournament_participants_tournament_id_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('tournament_participants', function (Blueprint $table) {
            $table->dropIndex('tournament_participants_tournament_id_status_index');
        });

        Schema::table('tournament_pairings', function (Blueprint $table) {
            $table->dropIndex('tournament_pairings_tournament_id_result_index');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropIndex('games_tournament_id_status_index');
        });
    }
};
