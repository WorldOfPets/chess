<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_move_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('ply');
            $table->char('side', 1);
            $table->string('san', 16);
            $table->string('uci', 8);
            $table->string('classification', 20)->default('unrated');
            $table->integer('eval_before')->nullable();
            $table->integer('eval_after')->nullable();
            $table->unsignedSmallInteger('centipawn_loss')->nullable();
            $table->string('best_move_uci', 8)->nullable();
            $table->string('best_move_san', 16)->nullable();
            $table->unsignedTinyInteger('depth')->default(2);
            $table->timestamps();

            $table->unique(['game_id', 'ply']);
            $table->index(['game_id', 'classification']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_move_analyses');
    }
};
