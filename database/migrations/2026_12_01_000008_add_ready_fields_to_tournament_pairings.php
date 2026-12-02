<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_pairings', function (Blueprint $table) {
            $table->timestamp('white_ready_at')->nullable()->after('is_bye');
            $table->timestamp('black_ready_at')->nullable()->after('white_ready_at');
        });
    }

    public function down(): void
    {
        Schema::table('tournament_pairings', function (Blueprint $table) {
            $table->dropColumn(['white_ready_at', 'black_ready_at']);
        });
    }
};
