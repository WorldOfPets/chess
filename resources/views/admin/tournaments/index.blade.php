@extends('layouts.app')

@section('title', 'Турниры — админ-панель — Гамбит')

@section('content')
<section class="admin-page">
    <div class="shell">
        <div class="page-hero-row" style="margin-bottom: 22px;">
            <div>
                <span class="eyebrow">Управление</span>
                <h1 style="font-size: clamp(2.2rem, 4vw, 3.2rem);">Турниры</h1>
                <p class="lead">Создание, запуск туров и завершение. Создавать турниры может только администратор.</p>
            </div>
            <a class="btn btn-primary" href="{{ route('admin.tournaments.create') }}"><x-icon name="plus" :size="17" /> Новый турнир</a>
        </div>

        @include('admin._tabs')

        <div class="panel">
            @if ($tournaments->isEmpty())
                <div class="round-empty" style="padding: 34px; text-align:center;">Турниров нет. <a class="text-link" href="{{ route('admin.tournaments.create') }}">Создать первый</a>.</div>
            @else
                <div class="standings-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Название</th>
                                <th>Статус</th>
                                <th>Участники</th>
                                <th class="hide-mobile">Туры</th>
                                <th class="hide-mobile">Контроль</th>
                                <th><span class="sr-only">Действия</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tournaments as $tournament)
                                <tr>
                                    <td>
                                        <a href="{{ route('admin.tournaments.show', $tournament) }}"><strong>{{ $tournament->name }}</strong></a>
                                        <div class="meta-row" style="margin-top:2px;">#{{ $tournament->id }} · {{ $tournament->created_at->format('d.m.Y') }}</div>
                                    </td>
                                    <td><x-status-badge :status="$tournament->status" :label="$tournament->status->label()" /></td>
                                    <td>{{ $tournament->participants_count }} / {{ $tournament->max_players }}</td>
                                    <td class="hide-mobile">{{ $tournament->current_round }} / {{ $tournament->rounds }}</td>
                                    <td class="hide-mobile">{{ $tournament->timeControlLabel() }}</td>
                                    <td class="table-actions">
                                        <a class="btn btn-outline btn-sm" href="{{ route('admin.tournaments.show', $tournament) }}">Управление</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        {{ $tournaments->links() }}
    </div>
</section>
@endsection
