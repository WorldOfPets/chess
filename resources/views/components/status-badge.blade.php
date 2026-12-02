@props(['status', 'label' => null])

@php
    $value = $status instanceof \BackedEnum ? $status->value : (string) $status;
    $classes = [
        'active' => 'is-live',
        'waiting' => 'is-waiting',
        'finished' => 'is-finished',
        'aborted' => 'is-aborted',
        'registration' => 'is-registration',
        'running' => 'is-running',
        'draft' => 'is-finished',
    ];
    $labels = [
        'active' => 'Идёт партия',
        'waiting' => 'Ждём соперника',
        'finished' => 'Завершена',
        'aborted' => 'Отменена',
        'registration' => 'Регистрация',
        'running' => 'Идёт турнир',
        'draft' => 'Черновик',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'status-badge '.($classes[$value] ?? '')]) }}>
    {{ $label ?? ($labels[$value] ?? $value) }}
</span>
