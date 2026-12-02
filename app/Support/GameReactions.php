<?php

declare(strict_types=1);

namespace App\Support;

final class GameReactions
{
    /**
     * @return array<string, string>
     */
    public static function emojis(): array
    {
        return [
            'smile' => '😀',
            'laugh' => '😂',
            'wow' => '😮',
            'cool' => '😎',
            'clap' => '👏',
            'fire' => '🔥',
            'handshake' => '🤝',
            'think' => '🤔',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function phrases(): array
    {
        return [
            'nice_move' => 'Хороший ход!',
            'beautiful' => 'Красиво!',
            'thinking' => 'Сейчас подумаю…',
            'classic' => 'Классика!',
            'unexpected' => 'Не ожидал!',
            'well_played' => 'Отличная партия!',
            'keep_going' => 'Играем дальше',
            'royal' => 'Королевский ход!',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return self::emojis() + self::phrases();
    }

    public static function label(string $key): string
    {
        return self::all()[$key] ?? 'Реакция';
    }

    public static function isAllowed(string $key): bool
    {
        return array_key_exists($key, self::all());
    }
}
