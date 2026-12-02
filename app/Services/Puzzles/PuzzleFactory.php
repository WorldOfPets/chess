<?php

declare(strict_types=1);

namespace App\Services\Puzzles;

use PChess\Chess\Chess;
use PChess\Chess\Move;

/**
 * Turns a raw Lichess puzzle sample into the small, local puzzle format.
 *
 * The source sample stores the position before the opponent's last move.
 * We apply that move first, then keep the solver's line. Every incoming
 * position and every move is validated by p-chess; a broken sample is
 * skipped instead of reaching the catalogue.
 */
final class PuzzleFactory
{
    /** @var array<string, string> */
    public const CATEGORY_LABELS = [
        'opening' => 'Дебют',
        'middlegame' => 'Миттельшпиль',
        'tactics' => 'Тактика',
        'defense' => 'Защита',
        'mate' => 'Мат',
        'endgame' => 'Эндшпиль',
    ];

    /** @var array<string, string> */
    private const MOTIF_LABELS = [
        'fork' => 'Вилка',
        'pin' => 'Связка',
        'skewer' => 'Сквозной удар',
        'discoveredAttack' => 'Открытое нападение',
        'doubleCheck' => 'Двойной шах',
        'deflection' => 'Отвлечение',
        'attraction' => 'Завлечение',
        'sacrifice' => 'Жертва',
        'clearance' => 'Освобождение линии',
        'interference' => 'Перекрытие',
        'intermezzo' => 'Промежуточный ход',
        'xRayAttack' => 'Рентген',
        'zugzwang' => 'Цугцванг',
        'trappedPiece' => 'Запертая фигура',
        'capturingDefender' => 'Устранение защитника',
        'hangingPiece' => 'Свободная фигура',
        'backRankMate' => 'Мат по последней горизонтали',
        'smotheredMate' => 'Спёртый мат',
        'anastasiaMate' => 'Мат Анастасии',
        'arabianMate' => 'Арабский мат',
        'bodenMate' => 'Мат Бодена',
        'dovetailMate' => 'Ласточкин хвост',
        'hookMate' => 'Мат крюком',
        'operaMate' => 'Оперный мат',
        'pillsburysMate' => 'Мат Пиллсбери',
        'triangleMate' => 'Треугольный мат',
        'promotion' => 'Превращение пешки',
        'advancedPawn' => 'Проходная пешка',
    ];

    /** @var array<int, string> */
    private const MATE_THEMES = [
        'mate',
        'anastasiaMate',
        'arabianMate',
        'backRankMate',
        'bodenMate',
        'dovetailMate',
        'doubleBishopMate',
        'hookMate',
        'killBoxMate',
        'operaMate',
        'pillsburysMate',
        'smotheredMate',
        'swallowTailMate',
        'triangleMate',
        'vukovicMate',
    ];

    /** @var array<int, string> */
    private const TACTIC_THEMES = [
        'fork',
        'pin',
        'skewer',
        'discoveredAttack',
        'doubleCheck',
        'deflection',
        'attraction',
        'sacrifice',
        'clearance',
        'interference',
        'intermezzo',
        'xRayAttack',
        'zugzwang',
        'trappedPiece',
        'capturingDefender',
        'hangingPiece',
    ];

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>|null
     */
    public function fromLichessSample(string $id, array $entry): ?array
    {
        $fen = (string) ($entry['fen'] ?? '');
        $rawMoves = array_values(array_filter((array) ($entry['moves'] ?? []), 'is_string'));

        if ($fen === '' || count($rawMoves) < 2) {
            return null;
        }

        try {
            $chess = new Chess($fen);
        } catch (\Throwable) {
            return null;
        }

        if ($this->applyUci($chess, $rawMoves[0]) === null) {
            return null;
        }

        $puzzleFen = $chess->fen();

        try {
            $puzzle = new Chess($puzzleFen);
        } catch (\Throwable) {
            return null;
        }

        $solution = array_slice($rawMoves, 1);

        if ($solution === []) {
            return null;
        }

        if ($this->applyUci($puzzle, $solution[0]) === null) {
            return null;
        }

        $line = $this->lineSan($puzzleFen, $solution);

        if ($line === null) {
            return null;
        }

        $themes = $this->themes($entry['themes'] ?? []);
        $side = (string) (new Chess($puzzleFen))->turn;
        $pieceCount = $this->pieceCount($puzzleFen);
        $category = $this->category($themes, $pieceCount);
        $rating = (int) ($entry['rating'] ?? 0);

        return [
            'id' => $id,
            'fen' => $puzzleFen,
            'side' => $side,
            'rating' => $rating,
            'themes' => $themes,
            'category' => $category,
            'category_label' => self::CATEGORY_LABELS[$category],
            'title' => $this->title($themes, $category),
            'difficulty' => $this->difficulty($rating),
            'hint' => $this->hint($themes, $category),
            'solution' => $solution,
            'line_san' => $line,
            'first_move' => $solution[0],
            'first_san' => $line[0],
            'source' => 'https://lichess.org/training/'.$id,
            'game_url' => (string) ($entry['gameUrl'] ?? ''),
        ];
    }

    /**
     * @return array{themes: array<int, string>, category: string, category_label: string, title: string, difficulty: string, hint: string}
     */
    public function metadata(string $fen, mixed $themes, int $rating = 1200): array
    {
        $themes = $this->themes($themes);
        $category = $this->category($themes, $this->pieceCount($fen));

        return [
            'themes' => $themes,
            'category' => $category,
            'category_label' => self::CATEGORY_LABELS[$category],
            'title' => $this->title($themes, $category),
            'difficulty' => $this->difficulty($rating),
            'hint' => $this->hint($themes, $category),
        ];
    }

    /**
     * @param  array<int, string>  $themes
     */
    public function category(array $themes, int $pieceCount): string
    {
        if (in_array('defensiveMove', $themes, true)) {
            return 'defense';
        }

        if ($this->hasMate($themes)) {
            return 'mate';
        }

        if (array_intersect($themes, self::TACTIC_THEMES) !== []) {
            return 'tactics';
        }

        if (in_array('opening', $themes, true)) {
            return 'opening';
        }

        if ($pieceCount <= 12 || in_array('endgame', $themes, true)) {
            return 'endgame';
        }

        return 'middlegame';
    }

    /**
     * @param  array<int, string>  $themes
     */
    public function title(array $themes, string $category): string
    {
        if ($category === 'mate') {
            foreach ($themes as $theme) {
                if (preg_match('/^mateIn(\d+)$/', $theme, $matches) === 1) {
                    return 'Мат в '.$matches[1];
                }
            }

            foreach (self::MATE_THEMES as $theme) {
                if (in_array($theme, $themes, true) && isset(self::MOTIF_LABELS[$theme])) {
                    return self::MOTIF_LABELS[$theme];
                }
            }

            return 'Мат';
        }

        foreach (self::MOTIF_LABELS as $theme => $label) {
            if (in_array($theme, $themes, true)) {
                return $label;
            }
        }

        if (in_array('quietMove', $themes, true)) {
            return 'Тихий ход';
        }

        if (in_array('crushing', $themes, true)) {
            return 'Решающий удар';
        }

        return match ($category) {
            'defense' => 'Защита',
            'opening' => in_array('advantage', $themes, true) ? 'Перевес в дебюте' : 'Дебютный удар',
            'endgame' => 'Точный эндшпиль',
            'tactics' => 'Тактический удар',
            'middlegame' => in_array('advantage', $themes, true) ? 'Точный ход' : 'Лучший ход',
            default => 'Лучший ход',
        };
    }

    /**
     * @param  array<int, string>  $themes
     */
    public function hint(array $themes, string $category): string
    {
        if ($category === 'defense') {
            return 'Ищите ресурс, который снимает угрозу. Считайте шахи и взятия соперника.';
        }

        $motifHints = [
            'fork' => 'Одна фигура может атаковать сразу две цели.',
            'pin' => 'Свяжите фигуру с более ценной целью.',
            'skewer' => 'Заставьте ценную фигуру уйти с линии.',
            'discoveredAttack' => 'Освободите линию для скрытой атаки.',
            'doubleCheck' => 'Двойной шах нельзя закрыть одним ходом.',
            'deflection' => 'Отвлеките защитника от ключевого поля.',
            'attraction' => 'Заманите фигуру на неудачное поле.',
            'sacrifice' => 'Пожертвуйте материал ради форсированной атаки.',
            'clearance' => 'Освободите поле или линию для решающего хода.',
            'interference' => 'Перекройте линию защиты.',
            'intermezzo' => 'Между очевидным взятием и ответом есть сильный промежуточный ход.',
            'trappedPiece' => 'Найдите фигуру, у которой нет безопасных полей.',
            'capturingDefender' => 'Уберите защитника ключевого поля.',
            'hangingPiece' => 'Проверьте, не осталась ли фигура без защиты.',
            'zugzwang' => 'Передайте очередь хода, чтобы соперник ухудшил позицию.',
            'xRayAttack' => 'Смотрите сквозь фигуру на линию атаки.',
            'promotion' => 'Пешка может стать ферзём или другой фигурой.',
        ];

        foreach ($motifHints as $theme => $hint) {
            if (in_array($theme, $themes, true)) {
                return $hint;
            }
        }

        return match ($category) {
            'mate' => 'Ищите форсированный мат: шах, отрезание полей, жертва.',
            'endgame' => 'Оцените активность короля и проходные пешки.',
            'opening' => 'Развивайте фигуры и боритесь за центр.',
            default => 'Сначала проверьте взятия, шахи и двойные удары.',
        };
    }

    public function difficulty(int $rating): string
    {
        return match (true) {
            $rating < 1000 => 'Новичок',
            $rating < 1300 => 'Лёгкая',
            $rating < 1600 => 'Средняя',
            $rating < 1900 => 'Сложная',
            default => 'Высокая',
        };
    }

    /**
     * @param  array<int, string>  $themes
     */
    private function hasMate(array $themes): bool
    {
        foreach ($themes as $theme) {
            if (str_starts_with($theme, 'mateIn') || in_array($theme, self::MATE_THEMES, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function themes(mixed $themes): array
    {
        if (is_string($themes)) {
            $themes = preg_split('/\s+/', trim($themes)) ?: [];
        }

        if (! is_array($themes)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $theme): string => (string) $theme, $themes),
            static fn (string $theme): bool => $theme !== '',
        )));
    }

    /**
     * @param  array<int, string>  $solution
     * @return array<int, string>|null
     */
    private function lineSan(string $fen, array $solution): ?array
    {
        try {
            $chess = new Chess($fen);
        } catch (\Throwable) {
            return null;
        }

        $line = [];

        foreach ($solution as $uci) {
            $move = $this->applyUci($chess, $uci);

            if ($move === null) {
                return null;
            }

            $line[] = (string) $move->san;
        }

        return $line;
    }

    private function applyUci(Chess $chess, string $uci): ?Move
    {
        if (strlen($uci) < 4) {
            return null;
        }

        return $chess->move([
            'from' => substr($uci, 0, 2),
            'to' => substr($uci, 2, 2),
            'promotion' => strlen($uci) > 4 ? substr($uci, 4, 1) : null,
        ]);
    }

    private function pieceCount(string $fen): int
    {
        $placement = explode(' ', $fen)[0] ?? '';
        $count = 0;

        foreach (str_split($placement) as $char) {
            if (ctype_alpha($char)) {
                $count++;
            }
        }

        return $count;
    }
}
