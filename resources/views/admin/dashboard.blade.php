@extends('layouts.app')

@section('title', 'Админ-панель — Гамбит')

@section('content')
<section class="admin-page">
    <div class="shell">
        <div class="page-hero-row" style="margin-bottom: 22px;">
            <div>
                <span class="eyebrow">Пульт клуба</span>
                <h1 style="font-size: clamp(2.2rem, 4vw, 3.2rem);">Обзор</h1>
                <p class="lead">Турниры, регистрации и live-партии. Доступ только для администраторов.</p>
            </div>
            <a class="btn btn-primary" href="{{ route('admin.tournaments.create') }}"><x-icon name="plus" :size="17" /> Новый турнир</a>
        </div>

        @include('admin._tabs')

        <div class="stat-grid">
            <div class="stat-card"><span>Игроки</span><strong>{{ $stats['users'] }}</strong></div>
            <div class="stat-card"><span>Активные партии</span><strong>{{ $stats['active_games'] }}</strong></div>
            <div class="stat-card"><span>Идут турниры</span><strong>{{ $stats['running'] }}</strong></div>
            <div class="stat-card"><span>Открыта запись</span><strong>{{ $stats['registrations'] }}</strong></div>
        </div>

        <div class="admin-grid">
            <div class="panel">
                <div class="panel-pad" style="padding-bottom: 8px;">
                    <div class="panel-head">
                        <div>
                            <h2>Турниры</h2>
                            <p>Последние созданные события</p>
                        </div>
                        <a class="text-link" href="{{ route('admin.tournaments.index') }}">Все <x-icon name="arrow-right" :size="15" /></a>
                    </div>
                </div>
                @if ($tournaments->isEmpty())
                    <p class="round-empty" style="padding: 24px;">Турниров пока нет. Создайте первый.</p>
                @else
                    <div class="standings-wrap">
                        <table class="data-table">
                            <thead><tr><th>Название</th><th>Статус</th><th>Участники</th><th><span class="sr-only">Действия</span></th></tr></thead>
                            <tbody>
                                @foreach ($tournaments as $tournament)
                                    <tr>
                                        <td><a href="{{ route('admin.tournaments.show', $tournament) }}">{{ $tournament->name }}</a></td>
                                        <td><x-status-badge :status="$tournament->status" :label="$tournament->status->label()" /></td>
                                        <td>{{ $tournament->participants_count }} / {{ $tournament->max_players }}</td>
                                        <td class="table-actions"><a class="text-link" href="{{ route('admin.tournaments.show', $tournament) }}">Открыть</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="panel">
                <div class="panel-pad" style="padding-bottom: 8px;">
                    <div class="panel-head">
                        <div>
                            <h2>Live-партии</h2>
                            <p>Идут прямо сейчас</p>
                        </div>
                    </div>
                </div>
                @if ($liveGames->isEmpty())
                    <p class="round-empty" style="padding: 24px;">Активных партий нет.</p>
                @else
                    <div style="display: grid; gap: 1px;">
                        @foreach ($liveGames as $game)
                            <a href="{{ route('games.show', $game) }}" style="display: flex; align-items: center; gap: 10px; padding: 12px 18px; border-top: 1px solid var(--line); font-size: 12px;">
                                <span class="status-dot" style="width:7px;height:7px;border-radius:50%;background:var(--success);"></span>
                                <span style="flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">{{ $game->white_name }} — {{ $game->black_name }}</span>
                                <span class="mono muted">{{ $game->code }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</section>
@endsection
