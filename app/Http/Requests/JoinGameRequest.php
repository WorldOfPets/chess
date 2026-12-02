<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\GameCode;
use Illuminate\Foundation\Http\FormRequest;

class JoinGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');

        if (is_string($code)) {
            $this->merge(['code' => GameCode::normalize($code)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'between:6,8'],
            'player_name' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Введите код партии.',
            'code.between' => 'Код партии состоит из 6–8 символов.',
            'player_name.max' => 'Имя не должно быть длиннее 40 символов.',
        ];
    }

    public function playerName(): string
    {
        return trim((string) ($this->validated('player_name') ?: 'Гость'));
    }
}
