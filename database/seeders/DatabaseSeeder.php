<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Пользователи появляются после входа через Яндекс ID.
        // Администраторы назначаются через CHESS_ADMIN_YANDEX_IDS или chess:grant-admin.
    }
}
