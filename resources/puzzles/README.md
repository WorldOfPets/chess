# Задачки

## Полная база Lichess

После импорта приложение читает задачи из таблицы `puzzles`. Если таблица пуста
(например, на свежей установке или в тестах), используется компактный локальный
банк `bank.json` из 100 задач.

Полный датасет Lichess Puzzles — CC0:

<https://database.lichess.org/#puzzles>

Скачайте `lichess_db_puzzle.csv.zst`, распакуйте в
`storage/app/puzzles/lichess_db_puzzle.csv` и выполните:

```bash
php artisan puzzles:import-lichess --fresh
```

Для проверки импорта на срезе данных:

```bash
php artisan puzzles:import-lichess --limit=5000 --fresh
```

## Что лежит в таблице

`puzzles` хранит только данные, нужные приложению:

- `puzzle_id` — ID Lichess;
- `fen` — позиция **до** хода соперника;
- `setup_move` — ход соперника, который приводит к позиции задачи;
- `solution` — оставшаяся линия в UCI;
- `rating`, `themes`, `category`, `category_order`, `title`, `difficulty`,
  `hint`, `side`, `source`, `game_url`.

Проверка решения идёт на сервере. В браузер не передаются `solution`,
`first_move` и ответ до нажатия «Показать ответ».

## Алгоритм темы

`PuzzleFactory` классифицирует задачу по темам Lichess и количеству фигур:

- `defensiveMove` → «Защита»;
- матовые темы → «Мат»;
- тактические мотивы → «Тактика»;
- `opening` → «Дебют»;
- мало фигур или `endgame` → «Эндшпиль»;
- остальное → «Миттельшпиль».

Тема, сложность и подсказка вычисляются при импорте. Позиция и линия
дополнительно проверяются через `p-chess/chess` при открытии конкретной задачи.

## Локальный банк на 100 задач

`bank.json` остаётся резервом для пустой базы и тестов. Его можно пересобрать
из CC0-выборки [BucciMobile/SchachKenner](https://github.com/BucciMobile/SchachKenner/tree/main/data/puzzles):

```bash
php artisan puzzles:build
```

При сборке применяется ход соперника, проверяются FEN и линия через
`p-chess/chess`, затем выбираются 100 задач с квотами по темам и рейтингу.
