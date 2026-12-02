@php
    $limit = min($tournament->max_players, (int) config('chess.max_tournament_players', 120));
    $count = $tournament->participants_count ?? $tournament->participants->count();
    $percent = $limit > 0 ? min(100, round($count / $limit * 100)) : 0;
    $date = $tournament->starts_at?->copy()->locale('ru')->translatedFormat('j F, H:i');
@endphp

<article class="tournament-card">
    <div class="tournament-body">
        <h2><a href="{{ route('tournaments.show', $tournament) }}">{{ $tournament->name }}</a></h2>
        <div class="meta-row">
            <span class="meta-row">
                <x-icon name="calendar" :size="14" />
                {{ $date ?? 'Дата — по готовности' }}
            </span>
            <span class="dot-sep"></span>
            <span>{{ $tournament->timeControlLabel() }}</span>
            <span class="dot-sep"></span>
            <span>{{ $tournament->format?->shortLabel() ?? 'Швейцарка' }}</span>
        </div>
        <div class="capacity">
            <div class="capacity-bar"><i style="width: {{ $percent }}%"></i></div>
            <div class="capacity-label">
                <span>{{ $count }} из {{ $limit }} участников</span>
                <span>{{ $tournament->roundsLabel() }}</span>
            </div>
        </div>
        <div class="tournament-foot">
            <span class="meta-row">
                <x-icon name="users" :size="14" />
                {{ $tournament->isRegistration() ? 'Регистрация открыта' : $tournament->status->label() }}
            </span>
            <a class="text-link" href="{{ route('tournaments.show', $tournament) }}">
                Открыть <x-icon name="arrow-right" :size="15" />
            </a>
        </div>
    </div>
</article>
