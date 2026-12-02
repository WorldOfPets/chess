<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('registration')->index();
            $table->unsignedSmallInteger('max_players')->default(120);
            $table->unsignedTinyInteger('rounds')->default(7);
            $table->unsignedTinyInteger('current_round')->default(0);
            $table->unsignedSmallInteger('initial_seconds')->default(300);
            $table->unsignedSmallInteger('increment_seconds')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournaments');
    }
};
