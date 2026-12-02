@props([
    'fen' => 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1',
    'orientation' => 'w',
    'checkSquare' => null,
    'lastMove' => null,
    'interactive' => true,
])

@php
    $position = explode(' ', (string) $fen)[0] ?? '';
    $grid = [];
    $rankRows = explode('/', $position);
    $fileLetters = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];

    foreach ($rankRows as $rowIndex => $rankRow) {
        $fileIndex = 0;
        $length = strlen($rankRow);

        for ($i = 0; $i < $length; $i++) {
            $char = $rankRow[$i];

            if (ctype_digit($char)) {
                $fileIndex += (int) $char;
                continue;
            }

            if ($fileIndex < 8) {
                $grid[$rowIndex][$fileIndex] = $char;
            }

            $fileIndex++;
        }
    }

    $glyphs = [
        'p' => '♟', 'n' => '♞', 'b' => '♝', 'r' => '♜', 'q' => '♛', 'k' => '♚',
    ];
    $names = [
        'p' => 'пешка', 'n' => 'конь', 'b' => 'слон', 'r' => 'ладья', 'q' => 'ферзь', 'k' => 'король',
    ];

    $files = $orientation === 'b' ? array_reverse($fileLetters) : $fileLetters;
    $ranks = $orientation === 'b' ? range(1, 8) : range(8, 1);
    $lastFrom = is_array($lastMove) ? ($lastMove['from'] ?? null) : null;
    $lastTo = is_array($lastMove) ? ($lastMove['to'] ?? null) : null;
@endphp

<div
    class="board-stage"
    data-board
    data-orientation="{{ $orientation }}"
    data-interactive="{{ $interactive ? '1' : '0' }}"
    data-fen="{{ $fen }}"
>
    <div class="board" role="group" aria-label="Шахматная доска">
        @foreach ($ranks as $rank)
            @foreach ($files as $file)
                @php
                    $fileIndex = (int) array_search($file, $fileLetters, true);
                    $rowIndex = 8 - $rank;
                    $piece = $grid[$rowIndex][$fileIndex] ?? null;
                    $isWhitePiece = $piece !== null && ctype_upper($piece);
                    $type = $piece !== null ? strtolower($piece) : null;
                    $square = $file.$rank;
                    $isLight = ($fileIndex + $rank) % 2 === 0;
                    $pieceLabel = $piece === null
                        ? 'Пустая клетка '.$square
                        : ($names[$type] ?? 'фигура').', '.$square.' ('.($isWhitePiece ? 'белые' : 'чёрные').')';
                    if ($square === $checkSquare) {
                        $pieceLabel .= ' — шах';
                    }
                    if ($square === $lastFrom || $square === $lastTo) {
                        $pieceLabel .= ' — последний ход';
                    }
                    $showFile = ($orientation === 'w' && $rank === 1) || ($orientation === 'b' && $rank === 8);
                    $showRank = ($orientation === 'w' && $file === 'a') || ($orientation === 'b' && $file === 'h');
                    $classes = 'sq '.($isLight ? 'sq-light' : 'sq-dark');
                    if ($square === $checkSquare) $classes .= ' is-check';
                    if ($square === $lastFrom || $square === $lastTo) $classes .= ' is-last';
                @endphp

                @if ($interactive)
                    <button
                        type="button"
                        class="{{ $classes }}"
                        data-square="{{ $square }}"
                        aria-label="{{ $pieceLabel }}"
                        @if ($piece !== null) data-piece="{{ $type }}" data-piece-color="{{ $isWhitePiece ? 'w' : 'b' }}" @endif
                    >
                @else
                    <div
                        class="{{ $classes }}"
                        data-square="{{ $square }}"
                        role="img"
                        aria-label="{{ $pieceLabel }}"
                        @if ($piece !== null) data-piece="{{ $type }}" data-piece-color="{{ $isWhitePiece ? 'w' : 'b' }}" @endif
                    >
                @endif

                    @if ($piece !== null)
                        <span class="piece piece-{{ $isWhitePiece ? 'w' : 'b' }}" aria-hidden="true">{{ $glyphs[$type] ?? '' }}</span>
                    @endif
                    @if ($showFile)
                        <span class="coord coord-file" aria-hidden="true">{{ $file }}</span>
                    @endif
                    @if ($showRank)
                        <span class="coord coord-rank" aria-hidden="true">{{ $rank }}</span>
                    @endif

                @if ($interactive)
                    </button>
                @else
                    </div>
                @endif
            @endforeach
        @endforeach
    </div>

    <div class="board-arrows" data-board-arrows hidden aria-hidden="true"></div>
    <div class="board-eval" data-board-eval hidden aria-hidden="true"><i data-board-eval-fill></i></div>
</div>
