<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

final class GrantAdminCommand extends Command
{
    protected $signature = 'chess:grant-admin
                            {user : Yandex ID или e-mail пользователя}
                            {--revoke : Снять права администратора}';

    protected $description = 'Выдать или снять права администратора пользователю';

    public function handle(): int
    {
        $identifier = (string) $this->argument('user');
        $user = User::query()
            ->where('yandex_id', $identifier)
            ->orWhere('email', $identifier)
            ->first();

        if ($user === null) {
            $this->error('Пользователь не найден. Сначала войдите на сайт через Яндекс.');

            return self::FAILURE;
        }

        $user->is_admin = ! $this->option('revoke');
        $user->save();

        $this->info($user->is_admin
            ? 'Права администратора выданы: '.$user->name
            : 'Права администратора сняты: '.$user->name);

        return self::SUCCESS;
    }
}
