<?php

declare(strict_types=1);

return [
    'required' => 'Поле «:attribute» обязательно.',
    'string' => 'Поле «:attribute» должно быть строкой.',
    'integer' => 'Поле «:attribute» должно быть целым числом.',
    'boolean' => 'Поле «:attribute» должно быть логическим значением.',
    'date' => 'Поле «:attribute» должно содержать корректную дату.',
    'email' => 'Поле «:attribute» должно содержать корректный e-mail.',
    'regex' => 'Поле «:attribute» имеет неверный формат.',
    'unique' => 'Такое значение «:attribute» уже используется.',
    'exists' => 'Выбранное значение «:attribute» не существует.',
    'in' => 'Выбранное значение «:attribute» недопустимо.',
    'confirmed' => 'Подтверждение «:attribute» не совпадает.',

    'max' => [
        'string' => 'Поле «:attribute» не должно быть длиннее :max символов.',
        'numeric' => 'Поле «:attribute» не должно быть больше :max.',
        'array' => 'Поле «:attribute» не должно содержать больше :max элементов.',
        'file' => 'Файл «:attribute» не должен быть больше :max КБ.',
    ],

    'min' => [
        'string' => 'Поле «:attribute» должно быть не короче :min символов.',
        'numeric' => 'Поле «:attribute» должно быть не меньше :min.',
        'array' => 'Поле «:attribute» должно содержать хотя бы :min элементов.',
        'file' => 'Файл «:attribute» должен быть не меньше :min КБ.',
    ],

    'between' => [
        'string' => 'Поле «:attribute» должно быть от :min до :max символов.',
        'numeric' => 'Поле «:attribute» должно быть от :min до :max.',
        'array' => 'Поле «:attribute» должно содержать от :min до :max элементов.',
        'file' => 'Файл «:attribute» должен быть от :min до :max КБ.',
    ],

    'attributes' => [
        'name' => 'название',
        'description' => 'описание',
        'player_name' => 'имя',
        'code' => 'код партии',
        'level' => 'уровень',
        'side' => 'сторона',
        'initial_minutes' => 'время партии',
        'increment' => 'добавка',
        'max_players' => 'количество участников',
        'rounds' => 'количество туров',
        'starts_at' => 'дата старта',
        'from' => 'начальная клетка',
        'to' => 'конечная клетка',
        'promotion' => 'фигура превращения',
        'accept' => 'решение по ничьей',
    ],
];
