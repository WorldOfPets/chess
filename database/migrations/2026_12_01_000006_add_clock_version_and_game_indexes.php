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
            $table->unsignedBigInteger('last_move_at_ms')->nullable()->after('last_move_at');
            $table->unsignedInteger('version')->default(0)->after('last_move_at_ms');
            $table->index('creator_id', 'games_creator_id_index');
        });

        Schema::table('tournament_participants', function (Blueprint $table) {
            $table->index('user_id', 'tournament_participants_user_id_index');
        });

        Schema::table('tournament_pairings', function (Blueprint $table) {
            $table->unique('game_id', 'tournament_pairings_game_id_unique');
            $table->index('white_user_id', 'tournament_pairings_white_user_id_index');
            $table->index('black_user_id', 'tournament_pairings_black_user_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('tournament_pairings', function (Blueprint $table) {
            $table->dropUnique('tournament_pairings_game_id_unique');
            $table->dropIndex('tournament_pairings_white_user_id_index');
            $table->dropIndex('tournament_pairings_black_user_id_index');
        });

        Schema::table('tournament_participants', function (Blueprint $table) {
            $table->dropIndex('tournament_participants_user_id_index');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropIndex('games_creator_id_index');
            $table->dropColumn(['last_move_at_ms', 'version']);
        });
    }
};
