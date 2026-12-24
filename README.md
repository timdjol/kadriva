# Cinema

Легальный гибридный онлайн-кинотеатр для стран СНГ: русскоязычный каталог, официальные варианты просмотра, трейлеры, избранное и продолжение просмотра. Проект не хранит фильмы и не обходит DRM, CORS или геоблокировки.

Стек: PHP 8.3+, Laravel 13, Sanctum, Filament 5, Vue 3, Vue Router, Pinia, Vite, MySQL/SQLite и Redis. Архитектура и решения описаны в [PLAN.md](PLAN.md), REST-контракт — в [openapi.yaml](openapi.yaml).

## Быстрый запуск (SQLite)

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed
npm install
npm run build
php artisan serve
```

Откройте:

- приложение: <http://127.0.0.1:8000>
- админ-панель: <http://127.0.0.1:8000/admin>
- health check: <http://127.0.0.1:8000/up>
- sitemap: <http://127.0.0.1:8000/sitemap.xml>

Для разработки с Vite, очередью и логами:

```bash
composer run dev
```

## Docker (MySQL + Redis)

```bash
cp .env.example .env
php artisan key:generate
docker compose build
docker compose up -d
docker compose exec app php artisan migrate --seed
```

Приложение будет доступно на <http://localhost:8080>. Для остановки: `docker compose down`. Данные MySQL сохраняются в volume `mysql-data`.

## Demo-аккаунты

Пароль для всех: `password`.

- `admin@example.com` — администратор;
- `editor@example.com` — редактор;
- `user@example.com` — пользователь.

Пользователи с ролью `user` не имеют доступа к `/admin`.

## TMDB

Добавьте серверный ключ в `.env`:

```dotenv
TMDB_TOKEN=
# или ключ v3:
TMDB_API_KEY=
TMDB_BASE_URL=https://api.themoviedb.org/3
```

Ключ не имеет префикса `VITE_` и не включается в клиентский bundle. Без ключа приложение работает на demo-данных. Импорт одной карточки из админки или команды:

```bash
php artisan tmdb:import movie 21028 --publish
```

Массовая загрузка популярного идёт через очередь:

```bash
php artisan tmdb:sync --pages=2
php artisan queue:work
```

- новые карточки создаются черновиками; публикация — в админке («Карточки» → «Опубликовать») либо `--publish` / `TMDB_AUTO_PUBLISH=true`;
- повторный импорт не меняет slug, публикацию и уже заполненные название, описание и возрастной рейтинг;
- статусы, ошибки и ручной запуск — в админке, раздел «Импорт TMDB» (только для администратора);
- ежедневно в 04:00 UTC синхронизацию запускает scheduler: в production нужен cron `* * * * * php artisan schedule:run`, в Docker это сервис `scheduler`.

Перед публичным запуском необходимо отдельно проверить правила атрибуции и коммерческого использования TMDB.

## Видеопровайдеры

Режимы: `DIRECT`, `EMBED`, `EXTERNAL`, `TRAILER`, `UNAVAILABLE`. Приоритет выбирается сервером в этом порядке. `DIRECT` и `EMBED` нельзя сохранить без `legal_basis`; iframe дополнительно требует allowlist:

```dotenv
VIDEO_EMBED_HOSTS=player.example.org,video.partner.example
```

Трейлеры YouTube воспроизводятся на странице в официальном плеере `youtube-nocookie.com` после нажатия кнопки; `VIDEO_EMBED_HOSTS` для них не нужен. Другие трейлеры открываются по ссылке.

Общая часть главной кешируется на 10 минут и сбрасывается при изменении карточек, жанров и подборок.

Demo seed содержит только публичный тестовый MP4, внешнюю заглушку и trailer-заглушку. Они не являются production-интеграциями. Реальные ссылки добавляются только после юридической и технической проверки.

Ссылки проверяются ежедневно в 05:00 UTC через очередь или вручную в админке:

```bash
php artisan sources:check
```

Результат виден в разделе «Источники видео». Неработающие источники не отключаются автоматически. `DIRECT` и `EMBED` добавляет и меняет только администратор: он обязан указать основание и подтвердить права, подтверждение сохраняется.

## Проверки

```bash
php artisan test
vendor/bin/pint --test
npm run build
composer audit
npm audit
```

## Ограничения MVP

- реальные видеопровайдеры и договоры не подключены;
- сброс/подтверждение email, семейные профили и социальный вход оставлены на следующий этап;
- метатеги, sitemap, JSON-LD и текстовое содержимое главной, каталога и карточек отдаёт сервер; интерфейс по-прежнему рендерится в браузере;
- проверка HLS, fullscreen и управления пультом на TCL 65C6K выполняется вручную;
- production требует HTTPS, отдельные секреты, backup MySQL, мониторинг queue/logs и юридическую проверку для каждой страны.
