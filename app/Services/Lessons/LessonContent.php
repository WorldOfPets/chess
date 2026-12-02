<?php

declare(strict_types=1);

namespace App\Services\Lessons;

final class LessonContent
{
    /**
     * @param  array<int, array<string, mixed>>  $steps
     * @return array<string, mixed>
     */
    public static function lesson(
        string $slug,
        string $title,
        string $summary,
        array $steps,
        int $minutes = 5,
        int $level = 1,
    ): array {
        return [
            'slug' => $slug,
            'title' => $title,
            'summary' => $summary,
            'minutes' => $minutes,
            'level' => $level,
            'steps' => $steps,
        ];
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $arrows
     * @param  array<int, string>  $highlights
     * @return array<string, mixed>
     */
    public static function explain(
        string $title,
        string $text,
        string $fen,
        array $arrows = [],
        array $highlights = [],
        ?string $hint = null,
    ): array {
        return [
            'type' => 'explain',
            'title' => $title,
            'text' => $text,
            'hint' => $hint,
            'fen' => $fen,
            'arrows' => $arrows,
            'highlights' => $highlights,
        ];
    }

    /**
     * @param  array<int, string>  $expected  UCI moves accepted for this exercise.
     * @param  array<int, array{0: string, 1: string}>  $arrows
     * @param  array<int, string>  $highlights
     * @return array<string, mixed>
     */
    public static function move(
        string $title,
        string $text,
        string $fen,
        array $expected,
        ?string $reply = null,
        ?string $hint = null,
        ?string $success = null,
        array $arrows = [],
        array $highlights = [],
    ): array {
        return [
            'type' => 'move',
            'title' => $title,
            'text' => $text,
            'hint' => $hint,
            'fen' => $fen,
            'expected' => array_values($expected),
            'reply' => $reply,
            'success' => $success ?? 'Верно. Продолжаем.',
            'arrows' => $arrows,
            'highlights' => $highlights,
        ];
    }
}
