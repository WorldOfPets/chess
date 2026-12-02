<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTournamentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $knockout = $this->input('format') === 'knockout';

        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'format' => ['nullable', 'in:swiss,knockout'],
            'fill_with_bots' => ['nullable', 'boolean'],
            'third_place' => ['nullable', 'boolean'],
            'max_players' => ['required', 'integer', 'between:2,120'],
            'rounds' => $knockout
                ? ['nullable', 'integer']
                : ['required', 'integer', 'between:3,11'],
            'initial_minutes' => ['required', 'integer', 'between:1,90'],
            'increment' => ['required', 'integer', 'between:0,60'],
            'starts_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Введите название турнира.',
            'name.min' => 'Название должно быть не короче 3 символов.',
            'max_players.between' => 'В турнире может быть от 2 до 120 участников.',
            'rounds.between' => 'Количество туров — от 3 до 11.',
            'initial_minutes.between' => 'Время партии — от 1 до 90 минут.',
            'increment.between' => 'Добавка — от 0 до 60 секунд.',
            'starts_at.date' => 'Укажите корректную дату старта.',
        ];
    }
}
