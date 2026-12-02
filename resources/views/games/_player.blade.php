@php
    $player = $player ?? [];
    $isMe = $seat !== null && $seat === $side;
    $isTurn = $game->isActive() && $state['turn'] === $side;
    $isBot = (bool) ($player['is_bot'] ?? false);
    $name = $player['name'] ?? 'Ожидаем соперника';
    $initials = mb_strtoupper(mb_substr(trim($name), 0, 1) ?: '?');
    $ms = (int) ($player['time_ms'] ?? $game->timeFor($side));
    $minutes = intdiv($ms, 60000);
    $seconds = intdiv($ms % 60000, 1000);
    $clockText = $ms < 10000 && $ms > 0
        ? sprintf('0:%04.1f', $ms / 1000)
        : $minutes.':'.str_pad((string) $seconds, 2, '0', STR_PAD_LEFT);
    $botTitle = $isBot ? (config('chess.bots')[$player['bot_level']]['title'] ?? 'Бот') : null;
    $captured = $side === 'w'
        ? ($state['captured_by_white'] ?? [])
        : ($state['captured_by_black'] ?? []);
    $capturedGlyphs = $side === 'w'
        ? ['q' => '♛', 'r' => '♜', 'b' => '♝', 'n' => '♞', 'p' => '♟']
        : ['q' => '♕', 'r' => '♖', 'b' => '♗', 'n' => '♘', 'p' => '♙'];
    $capturedText = '';
    foreach ($capturedGlyphs as $pieceType => $pieceGlyph) {
        $capturedText .= str_repeat($pieceGlyph, (int) ($captured[$pieceType] ?? 0));
    }
    $balance = (int) ($state['material_balance'] ?? 0);
    $advantage = $side === 'w' ? $balance : -$balance;
@endphp

<div
    class="player-card {{ $isTurn ? 'is-turn' : '' }} {{ $isMe ? 'is-me' : '' }}"
    data-player="{{ $side }}"
>
    <span class="player-avatar">
        @if (! empty($player['avatar']))
            <img src="{{ $player['avatar'] }}" alt="" width="42" height="42" referrerpolicy="no-referrer">
        @elseif ($isBot)
            <x-icon name="bot" :size="21" />
        @else
            {{ $initials }}
        @endif
    </span>
    <div class="player-info">
        <div class="player-name">
            <span class="side-dot {{ $side === 'w' ? 'white' : 'black' }}" aria-hidden="true"></span>
            <span>{{ $name }}</span>
            @if ($isMe) <span class="bye-tag">Вы</span> @endif
            @if ($isBot) <span class="bye-tag">Бот</span> @endif
        </div>
        <div class="player-meta">
            {{ $side === 'w' ? 'Белые' : 'Чёрные' }}
            @if ($isBot)
                <span class="dot-sep"></span>
                <span>уровень {{ $player['bot_level'] }}</span>
            @elseif ($isMe)
                <span class="dot-sep"></span>
                <span>ваша сторона</span>
            @endif
        </div>
        <span
            class="player-captured {{ $capturedText !== '' ? 'has-pieces' : '' }}"
            data-captured="{{ $side }}"
            aria-label="Взятые фигуры: {{ $capturedText !== '' ? $capturedText : 'нет' }}"
        >
            <span class="captured-pieces" data-captured-pieces>{{ $capturedText }}</span>
            <span class="captured-score {{ $advantage > 0 ? 'is-plus' : '' }}" data-captured-score>{{ $advantage > 0 ? '+'.$advantage : '' }}</span>
        </span>
    </div>
    <span
        class="clock {{ $ms > 0 && $ms < 10000 ? 'is-low' : '' }}"
        data-clock="{{ $side }}"
        data-time="{{ $ms }}"
        role="timer"
        aria-label="Время: {{ $clockText }}{{ $ms > 0 && $ms < 10000 ? ', мало времени' : '' }}"
    >{{ $clockText }}</span>
</div>
