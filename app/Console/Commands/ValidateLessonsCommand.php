<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Lessons\LessonRepository;
use Illuminate\Console\Command;
use PChess\Chess\Chess;

final class ValidateLessonsCommand extends Command
{
    protected $signature = 'lessons:validate';

    protected $description = 'Проверяет FEN и ходы во всех уроках';

    public function handle(LessonRepository $lessons): int
    {
        $errors = [];
        $stepCount = 0;

        foreach ($lessons->allLessons() as $entry) {
            $lesson = $entry['lesson'];

            foreach ($lesson['steps'] as $index => $step) {
                $stepCount++;
                $label = $lesson['slug'].'#'.$index;

                try {
                    $chess = new Chess($step['fen']);
                } catch (\Throwable $exception) {
                    $errors[] = $label.': неверный FEN — '.$exception->getMessage();

                    continue;
                }

                foreach ($step['arrows'] ?? [] as $arrow) {
                    foreach ($arrow as $square) {
                        if (! preg_match('/^[a-h][1-8]$/', (string) $square)) {
                            $errors[] = $label.': неверная клетка стрелки '.$square;
                        }
                    }
                }

                foreach ($step['highlights'] ?? [] as $square) {
                    if (! preg_match('/^[a-h][1-8]$/', (string) $square)) {
                        $errors[] = $label.': неверная подсветка '.$square;
                    }
                }

                if ($step['type'] === 'demo') {
                    $probe = new Chess($step['fen']);

                    foreach ($step['line'] ?? [] as $ply) {
                        $uci = is_array($ply) ? (string) ($ply['uci'] ?? '') : (string) $ply;
                        $move = $probe->move([
                            'from' => substr($uci, 0, 2),
                            'to' => substr($uci, 2, 2),
                            'promotion' => strlen($uci) > 4 ? substr($uci, 4, 1) : null,
                        ]);

                        if ($move === null) {
                            $errors[] = $label.': нелегальный ход демонстрации '.$uci;
                            break;
                        }
                    }

                    continue;
                }

                if ($step['type'] !== 'move') {
                    continue;
                }

                if (($step['expected'] ?? []) === []) {
                    $errors[] = $label.': нет ожидаемого хода';

                    continue;
                }

                foreach ($step['expected'] as $uci) {
                    $probe = new Chess($step['fen']);
                    $move = $probe->move([
                        'from' => substr($uci, 0, 2),
                        'to' => substr($uci, 2, 2),
                        'promotion' => strlen($uci) > 4 ? substr($uci, 4, 1) : null,
                    ]);

                    if ($move === null) {
                        $errors[] = $label.': нелегальный ожидаемый ход '.$uci;

                        continue;
                    }

                    if (! empty($step['reply'])) {
                        $reply = $probe->move([
                            'from' => substr($step['reply'], 0, 2),
                            'to' => substr($step['reply'], 2, 2),
                            'promotion' => strlen($step['reply']) > 4 ? substr($step['reply'], 4, 1) : null,
                        ]);

                        if ($reply === null) {
                            $errors[] = $label.': нелегальный ответ '.$step['reply'].' после '.$uci;
                        }
                    }
                }
            }
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $this->info('Уроков: '.count($lessons->allLessons()).', шагов: '.$stepCount.'. Ошибок нет.');

        return self::SUCCESS;
    }
}
