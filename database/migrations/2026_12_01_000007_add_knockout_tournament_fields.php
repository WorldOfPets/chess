<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_bot')->default(false)->index();
            $table->unsignedTinyInteger('bot_level')->nullable();
        });

        Schema::table('tournaments', function (Blueprint $table) {
            $table->string('format', 20)->default('swiss')->after('status')->index();
            $table->boolean('fill_with_bots')->default(false);
            $table->boolean('third_place')->default(false);
        });

        Schema::table('tournament_pairings', function (Blueprint $table) {
            $table->foreignId('winner_user_id')
                ->nullable()
                ->after('result')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tournament_pairings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('winner_user_id');
        });

        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn(['format', 'fill_with_bots', 'third_place']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_bot', 'bot_level']);
        });
    }
};
