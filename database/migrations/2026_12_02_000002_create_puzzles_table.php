<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('puzzles', function (Blueprint $table): void {
            $table->id();
            $table->string('puzzle_id', 16)->unique();
            $table->text('fen');
            $table->string('setup_move', 8);
            $table->text('solution');
            $table->unsignedSmallInteger('rating');
            $table->text('themes');
            $table->string('category', 32);
            $table->unsignedTinyInteger('category_order');
            $table->string('title', 160);
            $table->string('difficulty', 32);
            $table->text('hint');
            $table->string('side', 1);
            $table->string('source', 255);
            $table->string('game_url', 255)->nullable();

            $table->index(['category', 'rating']);
            $table->index(['category_order', 'rating']);
            $table->index('rating');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('puzzles');
    }
};
