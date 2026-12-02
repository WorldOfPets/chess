<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('type', 20)->index();
            $table->string('status', 20)->default('waiting')->index();

            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('creator_side', 1)->nullable();

            $table->foreignId('white_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('black_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('white_name', 60)->nullable();
            $table->string('black_name', 60)->nullable();

            $table->unsignedTinyInteger('bot_level')->nullable();

            $table->unsignedSmallInteger('initial_seconds')->default(300);
            $table->unsignedSmallInteger('increment_seconds')->default(0);
            $table->unsignedInteger('white_time_ms');
            $table->unsignedInteger('black_time_ms');
            $table->timestamp('last_move_at')->nullable();

            $table->string('initial_fen', 100)->default('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1');
            $table->string('fen', 100)->default('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1');
            $table->char('turn', 1)->default('w');

            $table->string('result', 7)->nullable();
            $table->string('result_reason', 30)->nullable();
            $table->char('draw_offer_by', 1)->nullable();

            $table->foreignId('tournament_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('tournament_round')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->index(['tournament_id', 'tournament_round']);
            $table->index(['white_user_id', 'status']);
            $table->index(['black_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
