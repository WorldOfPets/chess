<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBotGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'player_name' => ['nullable', 'string', 'max:40'],
            'level' => ['required', 'integer', 'between:1,5'],
            'side' => ['required', 'in:w,b,random'],
            'initial_minutes' => ['required', 'integer', 'between:1,90'],
            'increment' => ['required', 'integer', 'between:0,60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'level.required' => 'Выберите уровень бота.',
            'level.between' => 'Уровень бота должен быть от 1 до 5.',
            'side.in' => 'Выберите цвет или случайную сторону.',
            'initial_minutes.required' => 'Укажите время партии.',
            'initial_minutes.between' => 'Время партии — от 1 до 90 минут.',
            'increment.between' => 'Добавка — от 0 до 60 секунд.',
            'player_name.max' => 'Имя не должно быть длиннее 40 символов.',
        ];
    }

    public function playerName(): string
    {
        return trim((string) ($this->validated('player_name') ?: 'Гость'));
    }
}
