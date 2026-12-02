<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('ply');
            $table->char('side', 1);
            $table->string('from_square', 2);
            $table->string('to_square', 2);
            $table->char('promotion', 1)->nullable();
            $table->string('san', 16);
            $table->string('uci', 8);
            $table->string('fen', 100);
            $table->unsignedInteger('time_left_ms')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['game_id', 'ply']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_moves');
    }
};
