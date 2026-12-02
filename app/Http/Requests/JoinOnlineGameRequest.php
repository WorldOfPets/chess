<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JoinOnlineGameRequest extends FormRequest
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
        ];
    }

    public function playerName(): string
    {
        return trim((string) ($this->validated('player_name') ?: 'Гость'));
    }
}
