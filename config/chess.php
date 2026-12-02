<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Администраторы
    |--------------------------------------------------------------------------
    |
    | Список Yandex ID через запятую. Пользователь с таким ID получает доступ
    | в административную панель при входе. Дополнительно роль можно выдать
    | командой `php artisan chess:grant-admin {yandex_id}`.
    |
    */

    'admin_yandex_ids' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CHESS_ADMIN_YANDEX_IDS', ''))
    ))),

    'code_length' => 8,

    'code_alphabet' => '23456789ABCDEFGHJKLMNPQRSTUVWXYZ',

    'max_tournament_players' => 120,

    /*
    |--------------------------------------------------------------------------
    | Long polling
    |--------------------------------------------------------------------------
    |
    | Короткий «висящий» запрос состояния. Клиент ждёт ход соперника,
    | а сервер отдаёт ответ сразу, как только меняется ревизия игры.
    | Количество одновременных ожиданий ограничено, чтобы не занять
    | все PHP-процессы на shared-хостинге.
    |
    */

    'long_poll' => [
        'enabled' => filter_var(env('CHESS_LONG_POLL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'max_wait' => max(2, min(12, (int) env('CHESS_LONG_POLL_WAIT', 8))),
        'max_slots' => max(1, min(20, (int) env('CHESS_LONG_POLL_SLOTS', 6))),
        'interval_ms' => max(150, min(1000, (int) env('CHESS_LONG_POLL_INTERVAL_MS', 300))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Уровни ботов
    |--------------------------------------------------------------------------
    */

    'bots' => [
        1 => [
            'name' => 'Новичок',
            'title' => 'Пешка',
            'elo' => '~600',
            'description' => 'Часто ошибается и любит случайные ходы. Для первых партий.',
            'depth' => 1,
            'time_ms' => 250,
            'noise' => 160,
            'quiescence' => false,
        ],
        2 => [
            'name' => 'Любитель',
            'title' => 'Конь',
            'elo' => '~1000',
            'description' => 'Замечает простые фигуры и базовые угрозы.',
            'depth' => 2,
            'time_ms' => 500,
            'noise' => 70,
            'quiescence' => false,
        ],
        3 => [
            'name' => 'Клубный игрок',
            'title' => 'Слон',
            'elo' => '~1400',
            'description' => 'Считает на пару ходов вперёд и наказывает за зевки.',
            'depth' => 3,
            'time_ms' => 900,
            'noise' => 30,
            'quiescence' => true,
        ],
        4 => [
            'name' => 'Кандидат',
            'title' => 'Ладья',
            'elo' => '~1800',
            'description' => 'Сильная тактика, оценка структуры пешек и активности фигур.',
            'depth' => 4,
            'time_ms' => 1300,
            'noise' => 10,
            'quiescence' => true,
        ],
        5 => [
            'name' => 'Мастер',
            'title' => 'Королева',
            'elo' => '~2200',
            'description' => 'Максимальная сила движка: глубокий поиск и позиционное давление.',
            'depth' => 5,
            'time_ms' => 1800,
            'noise' => 0,
            'quiescence' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Быстрые контроли времени
    |--------------------------------------------------------------------------
    */

    'time_presets' => [
        ['minutes' => 1, 'increment' => 0, 'label' => 'Пуля', 'hint' => '1 + 0'],
        ['minutes' => 3, 'increment' => 2, 'label' => 'Блиц', 'hint' => '3 + 2'],
        ['minutes' => 5, 'increment' => 0, 'label' => 'Блиц', 'hint' => '5 + 0'],
        ['minutes' => 5, 'increment' => 3, 'label' => 'Блиц', 'hint' => '5 + 3'],
        ['minutes' => 10, 'increment' => 0, 'label' => 'Рапид', 'hint' => '10 + 0'],
        ['minutes' => 10, 'increment' => 5, 'label' => 'Рапид', 'hint' => '10 + 5'],
        ['minutes' => 15, 'increment' => 10, 'label' => 'Рапид', 'hint' => '15 + 10'],
        ['minutes' => 30, 'increment' => 0, 'label' => 'Классика', 'hint' => '30 + 0'],
    ],

    'time_limits' => [
        'min_minutes' => 1,
        'max_minutes' => 90,
        'max_increment' => 60,
    ],

];
