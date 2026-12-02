<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $from = $this->input('from');
        $to = $this->input('to');
        $promotion = $this->input('promotion');

        $this->merge([
            'from' => is_string($from) ? strtolower($from) : $from,
            'to' => is_string($to) ? strtolower($to) : $to,
            'promotion' => is_string($promotion) && $promotion !== '' ? strtolower($promotion) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', 'regex:/^[a-h][1-8]$/'],
            'to' => ['required', 'string', 'regex:/^[a-h][1-8]$/'],
            'promotion' => ['nullable', 'string', 'in:q,r,b,n'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.required' => 'Не указана начальная клетка.',
            'to.required' => 'Не указана конечная клетка.',
            'from.regex' => 'Некорректная начальная клетка.',
            'to.regex' => 'Некорректная конечная клетка.',
            'promotion.in' => 'Некорректная фигура для превращения.',
        ];
    }
}
