# ECC — выбранные навыки и агенты

Этот проект использует часть материалов из репозитория
[affaan-m/ECC](https://github.com/affaan-m/ECC) (ECC 2.2.3, коммит
`4adeee6732a12d1540f49a4d50a38ce8c97f9a53`), лицензия MIT.

## Что взято

### Навыки → `.opencode/skills/`

| Навык | Зачем в проекте |
| --- | --- |
| `api-design` | Единые JSON-ответы игрового состояния и действий |
| `browser-qa` | Проверка интерфейса в браузере, консоль, адаптивность |
| `database-migrations` | Обратимые миграции, индексы, портируемость MySQL/SQLite |
| `deployment-patterns` | Деплой на обычный PHP-хостинг, health-check, чек-лист |
| `frontend-a11y` | Семантика, фокус, формы, доступность доски и диалогов |
| `git-workflow` | Гигиена истории и осмысленные коммиты |

### Агенты → `.opencode/agent/`

| Агент | Роль |
| --- | --- |
| `php-reviewer` | PSR-12, Eloquent, валидация, авторизация, тесты |
| `security-reviewer` | OAuth-only вход, гостевые места, турнирные лимиты, QR-коды |
| `tdd-guide` | Red → Green → Refactor для правил, часов и жеребьёвки |
| `database-reviewer` | Схема, индексы, транзакции, конкурентные ходы |
| `ui-reviewer` | Мобильный интерфейс, WCAG 2.2 AA, доска и таблицы |
| `laravel-architect` | Границы домена и ограничения shared-хостинга |

Исходные файлы ECC адаптированы под OpenCode: изменены frontmatter, модель и
инструменты, добавлен контекст шахматного Laravel-приложения. Смысловые
разделы и чек-листы сохранены.

## Лицензия ECC

```
MIT License

Copyright (c) 2026 Affaan Mustafa

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

# Unslop — навыки дизайна

В проект также установлены два навыка для редизайна интерфейса:

| Навык | Источник | Лицензия |
| --- | --- | --- |
| `unslop` | [heydamir/unslop](https://github.com/heydamir/unslop) | CC BY 4.0 |
| `unslop-ui` | [felipebasurto/unslop-ui](https://github.com/felipebasurto/unslop-ui) | MIT |

`unslop` создан Damir Sokolovsky ([@heydamir](https://x.com/heydamir),
[heydamir.design/unslop](https://heydamir.design/unslop)). Навык используется
как руководство по направлению, типографике, цвету, отступам и деталям
интерфейса. Текст лицензии и исходные файлы навыка сохранены в
`.opencode/skills/unslop/`.

`unslop-ui` используется для финальной очистки видимой копии и декоративных
элементов. Исходные файлы сохранены в `.opencode/skills/unslop-ui/`.

