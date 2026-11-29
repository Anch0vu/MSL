# Bot API v1 — интеграция Telegram/Discord-ботов с лигой

HTTP JSON API для внешних ботов и скриптов: регистрация игроков, привязка аккаунтов
мессенджеров к аккаунтам лиги, подача заявок (команда/организация/игрок), чтение
турниров, команд и расписания матчей.

- База: `https://cup.rut-miit.su/api/?r=bot/v1/<путь>` (mod_rewrite не нужен).
- Формат: только JSON (UTF-8). Все запросы — `Cache-Control: no-store`.
- Версия API: `1`. Ломающие изменения — только в `v2`; `v1` не меняет смысл полей.
- Машинная версия этой документации для LLM: `docs/bot-api.llms.txt`.

Код: `api/bot.php` (маршруты Bot API), таблицы `bot_tokens`, `bot_links` в `api/schema.sql`.
Заявки и регистрация переиспользуют те же функции, что и сайт (`insertApplication`,
`applyApplication`), поэтому бот и сайт видят одно и то же состояние.

## 1. Аутентификация

Два независимых уровня:

1. **Токен бота** — секрет конкретной интеграции (бота в Telegram, приложения Discord,
   скрипта). Передаётся заголовком:

   ```
   Authorization: Bearer mlb_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
   ```

   Допустим альтернативный заголовок `X-Msl-Token: mlb_...`. В базе хранится только
   SHA-256 дайджест, plaintext показывается один раз при выдаче.

2. **Участник** — внешняя личность в мессенджере, привязанная к аккаунту лиги:

   ```
   X-Msl-User: telegram:123456789
   ```

   Формат: `<provider>:<externalId>`, где provider — `telegram`, `discord`, `vk` или
   `generic`, externalId — 1–64 символа `[A-Za-z0-9_.:-]`. Для Telegram это числовой
   id чата, для Discord — snowflake пользователя.

Токен выдаётся организатором на сервере (раздел 9). Токен = полное доверие боту:
бот сам решает, какого участника предъявить, поэтому токен — серверный секрет,
никогда не в клиенте.

### Области доступа (scopes)

| scope      | что разрешает |
|------------|----------------|
| `read`     | GET-эндпоинты: `ping`, `tournaments`, `teams`, `matches`, `me`, `applications`, `application` |
| `register` | `POST accounts/register`, `POST accounts/link`, `POST accounts/unlink` |
| `apply`    | `POST applications` |
| `*`        | всё перечисленное |

Токену без нужного scope API отвечает `403 scope_denied`.

## 2. Успех и ошибки

Успех — `200 OK` и JSON-объект. В большинстве эндпоинтов есть `"ok": true`, но
списки возвращаются без него: ориентируйтесь на HTTP-статус.

Ошибка — HTTP 4xx/5xx и объект:

```json
{"error": "Текст для человека", "code": "machine_slug"}
```

`code` стабилен и предназначен для ветвления в коде бота; `error` может меняться.

| HTTP | code | смысл |
|------|------|-------|
| 400 | — | битый JSON / пустое тело |
| 401 | `missing_token` | нет заголовка `Authorization` |
| 401 | `bad_token` | токен не найден |
| 401 | `not_linked` | участник не передан или не привязан к аккаунту |
| 401 | `bad_credentials` | неверный логин/пароль при привязке |
| 403 | `revoked` | токен отозван |
| 403 | `expired` | истёк срок токена |
| 403 | `scope_denied` | у токена нет нужного scope |
| 403 | `banned` | аккаунт заблокирован организатором |
| 403 | `registration_closed` | приём заявок/регистрация закрыты |
| 404 | `unknown_route` | нет такого маршрута |
| 404 | `not_found` | объект не найден |
| 409 | `already_linked` | эта личность уже привязана (нужен `accounts/link`) |
| 409 | `identity_taken` | личность привязана к другому игроку (нужен `takeover`) |
| 409 | `login_taken` | логин занят |
| 410 | `code_expired` | код привязки с сайта истёк или использован |
| 422 | `bad_identity` / `bad_login` / `bad_password` / `discord_required` | не прошла валидация |
| 429 | `rate_limited` | слишком много запросов |
| 503 | `not_migrated` | не выполнен `php api/migrate.php` |
| 503 | `registration_closed` | очередь заявок переполнена / регистрация закрыта |
| 500 | — | внутренняя ошибка (пишется в лог сервера как `cup api: ...`) |

### Лимиты

- На IP по классу маршрута: регистрация — 20 за 10 мин, привязка/отвязка — 60 за 10 мин,
  заявка — 30 за 10 мин (настраивается в `api/config.php`: `bot_register_limit_per_10min`,
  `bot_link_limit_per_10min`, `bot_apply_limit_per_10min`).
- На токен — токен-бакет: всплеск 300 запросов, устойчиво 5 запросов/с.
- В режиме «только чтение» (резервный сервер) любые POST отвечают `503`.

## 3. Данные

### user (публичный профиль)

Как на сайте (`publicUser`): `id`, `login`, `name`, `nick`, `orgId`, `contact`,
`discord`, `position`, `mmr`, `avatar`, `steam`, `rankTier`, `dotaMmr`, `games`,
`links`, `badges`, `role`, `banned`, `tg` (bool — есть ли Telegram-привязка),
`createdAt`.

### participant

```json
{"ref": "telegram:123456789", "provider": "telegram", "externalId": "123456789", "username": "ivan"}
```

### application

Как `appOut` на сайте: `id`, `kind` (`team` | `organization` | `player`), `status`
(`pending` | `approved` | `declined`), `createdAt`, `tournamentId`, `contact`, `faculty`,
`orgId`, `userId`, `comment`, `note`, `decidedAt`, `team{name,tag}`, `players[]`,
`captain`, `nick`, `role`, `twitch`.

## 4. Служебное

### GET `ping`

Проверка токена и доступов.

```bash
curl -s -H "Authorization: Bearer $BOT_TOKEN" \
  'https://cup.rut-miit.su/api/?r=bot/v1/ping'
```

```json
{"ok":true,"api":"msl-bot","version":"1","serverTime":"2026-11-29T17:12:11+00:00",
 "site":"https://cup.rut-miit.su",
 "token":{"id":"bot-1bae1b7b2b84","kind":"telegram","scopes":["read","register","apply"]},
 "providers":["telegram","discord","vk","generic"]}
```

## 5. Регистрация и привязка

### POST `accounts/register` — новый аккаунт лиги из бота

Создаёт аккаунт и сразу привязывает внешнюю личность. Одна транзакция: если привязка
не удалась, аккаунт не создаётся.

Тело:

| поле | тип | обяз. | правила |
|------|-----|-------|---------|
| `provider` | string | да | `telegram`/`discord`/`vk`/`generic` |
| `externalId` | string | да | 1–64, `[A-Za-z0-9_.:-]` |
| `username` | string | нет | ник в мессенджере, ≤64 |
| `login` | string | да | 3–24, `[a-z0-9_.-]`, приводится к нижнему регистру |
| `password` | string | да | 8–128 символов |
| `name` | string | нет | отображаемое имя, ≤60; по умолчанию `username` |
| `discord` | string | нет | ≤64, сохраняется в профиль |
| `takeover` | bool | нет | забрать личность у другого игрока (см. `identity_taken`) |

```bash
curl -s -H "Authorization: Bearer $BOT_TOKEN" -H 'Content-Type: application/json' \
  -X POST 'https://cup.rut-miit.su/api/?r=bot/v1/accounts/register' \
  -d '{"provider":"telegram","externalId":"777000111","username":"kek",
       "login":"kek_777","password":"supersecret1","discord":"kek#1234"}'
```

```json
{"ok":true,
 "user":{"id":"u-1c44d1aa","login":"kek_777","name":"kek", ... ,"tg":true},
 "participant":{"ref":"telegram:777000111","provider":"telegram","externalId":"777000111","username":"kek"}}
```

Побочный эффект: для Telegram числовой `externalId` записывается в `users.tg_chat`,
так что напоминания сайта идут в этот же чат. Прежняя привязка этого чата к другому
игроку снимается.

Коды ошибок: `already_linked` (409) → используйте `accounts/link`; `login_taken` (409);
`bad_login`/`bad_password`/`bad_identity` (422); `registration_closed` (503, >5000 аккаунтов).

### POST `accounts/link` — привязать существующий аккаунт

Два способа подтвердить, что аккаунт принадлежит участнику.

**A. По логину и паролю:**

```json
{"provider":"telegram","externalId":"777000111","username":"kek",
 "login":"kek_777","password":"supersecret1"}
```

Неверные данные — `401 bad_credentials` (проверка времени выполняется всегда,
чтобы не палить существование логина).

**B. По одноразовому коду с сайта** (только Telegram): игрок нажимает «Привязать
Telegram» в кабинете сайта, получает код, вводит его боту; бот передаёт его сюда:

```json
{"provider":"telegram","externalId":"777000111","code":"a1b2c3d4"}
```

Код одноразовый, живёт ограниченное время; повтор — `410 code_expired`.

Во всех случаях: у игрока может быть только одна привязка на провайдера (новая
заменяет старую); личность, висящая на другом игроке, требует `"takeover": true`,
иначе `409 identity_taken`. Ответ — как у `accounts/register`.
При `banned` аккаунт привязать нельзя (`403 banned`).

### POST `accounts/unlink` — отвязать

Тело не нужно, участник — в `X-Msl-User`. Удаляет привязку и чистит `users.tg_chat`,
если он указывал на этот чат.

```json
{"ok":true}
```

## 6. Профиль участника

### GET `me`

Профиль, команды, которыми участник управляет, и его последние заявки.

```bash
curl -s -H "Authorization: Bearer $BOT_TOKEN" -H 'X-Msl-User: telegram:777000111' \
  'https://cup.rut-miit.su/api/?r=bot/v1/me'
```

```json
{"user":{...},"participant":{"ref":"telegram:777000111","provider":"telegram","externalId":"777000111","username":"kek"},
 "teams":[{"id":"team-...","name":"Kek Squad","tag":"KS","tournaments":["t1"]}],
 "applications":[{...}],"registrationOpen":true}
```

## 7. Заявки

### POST `applications` — заявка от участника

Тело — то же, что у сайта (см. `insertApplication`), плюс необязательные `discord`
и удобный `contact`.

| поле | тип | обяз. | правила |
|------|-----|-------|---------|
| `kind` | string | нет | `team` (по умолчанию) / `organization` / `player` |
| `tournamentId` | string | нет* | id турнира из `GET tournaments` |
| `contact` | string | нет | ≤120; по умолчанию `@<username>` участника |
| `discord` | string | нет | сохраняется в профиль до проверки |
| `comment` | string | нет | ≤500 |
| `faculty` | string | нет | ≤80 |
| `orgId` | string | нет | существующая организация |

Для `kind=team`:

```json
{"kind":"team",
 "team":{"name":"Kek Squad","tag":"KS"},
 "players":[{"nick":"kek","role":"igr","discord":"kek#1234"},
            {"nick":"kek2","role":"sup"}],
 "captain":"kek"}
```

Для `kind=organization`: `{"kind":"organization","organization":{"name":"...","short":"...","kind":"institute|club|department|other","description":"...","site":"https://..."}}`.

Для `kind=player`: `{"kind":"player","nick":"...","role":"...","twitch":"...","course":2}`.

У игрока в профиле должен быть заполнен Discord (`discord` в теле или на сайте),
иначе `422 discord_required` — этого требует статут лиги.

Ответ:

```json
{"ok":true,"id":"app-181d8cde","status":"approved","teamId":"team-5c86377d","auto":true}
```

`status=approved` означает, что заявка автоматически принята (настройка сайта
`autoApprove` включена) и команда/карточка уже созданы в документе сайта. Если
автоприём выключен или проверки не прошли — `status=pending`, заявку разбирает
организатор; `teamId`/`orgId` тогда отсутствуют.

### GET `applications` — мои заявки

Последние 50, новые сверху: `{"applications":[...]}`.

### GET `application&id=app-...` — одна моя заявка

`{"application":{...}}`; чужая или несуществующая — `404 not_found`.

## 8. Чтение данных лиги

### GET `tournaments`

```json
{"tournaments":[{"id":"t1","name":"MSL Cup","short":"MSL","game":"cs2","status":"live",
  "startDate":"2026-01-10","endDate":null,"format":"5x5","prize":"100k",
  "maxTeams":8,"registered":1,"registrationOpen":true,
  "url":"https://cup.rut-miit.su/#/t/t1"}],
 "registrationOpen":true,
 "registrationUrl":"https://cup.rut-miit.su/#/register"}
```

`registrationOpen` в турнире учитывает и глобальный приём заявок, и статус
`finished`. Используйте `registrationUrl`, чтобы отправить игрока на сайт.

### GET `teams`

```json
{"teams":[{"id":"team-a","name":"Alpha","tag":"ALP","orgId":"","tournaments":["t1"]}]}
```

### GET `matches`

Параметры (все необязательны):

| параметр | смысл |
|----------|-------|
| `tournamentId` | только матчи турнира |
| `status` | `scheduled` / `live` / `finished` |
| `after` | unix-время, только матчи не раньше; по умолчанию now − 7 дней |
| `limit` | 1–200, по умолчанию 50 |

```json
{"matches":[{"id":"2a05ff…","tournamentId":"t1","stage":"Group A",
  "title":"Alpha — Beta (MSL, Group A)",
  "teamA":{"id":"team-a","name":"Alpha"},"teamB":{"id":"team-b","name":"Beta"},
  "bo":3,"status":"scheduled","score":{"a":2,"b":1},
  "startAt":"2026-12-01T15:00:00+00:00",
  "url":"https://cup.rut-miit.su/api/?r=share&m=t1%7Cs1%7Cm1"}]}
```

`score.a`/`b` — `null`, если матч ещё не сыгран/не заведён. Сортировка по времени
старта, без времени — в конце.

## 9. Выдача и отзыв токенов (на сервере)

CLI, только на хосте лиги (`/var/www/cup`):

```bash
# выдать токен (plaintext печатается один раз)
php api/index.php bot-token-create \
  --label="Telegram @msl_bot" --kind=telegram \
  --scopes=read,register,apply --days=365

# список (без секретов)
php api/index.php bot-token-list

# отозвать немедленно
php api/index.php bot-token-revoke --id=bot-1bae1b7b2b84
```

- `--kind` — `telegram`/`discord`/`vk`/`generic` (метка, не влияет на права).
- `--scopes` — через запятую: `read,register,apply` или `*`.
- `--days` — срок жизни, `1..3650`, `0` (по умолчанию) — без срока.
- `--owner=<user-id>` — необязательная привязка к аккаунту организатора.

Токен хранится только как SHA-256; восстановить забытый токен нельзя — выдайте новый
и отзовите старый. `last_used_at` обновляется не чаще раза в минуту.

### Установка

Первый деплой после обновления — один раз прогнать миграцию (создаёт `bot_tokens` и
`bot_links`, идемпотентно):

```bash
php api/migrate.php
```

До миграции Bot API отвечает `503 not_migrated`.

## 10. Типовые сценарии

### Telegram: `/start`

1. Бот берёт `message.from.id` и `message.from.username`.
2. `GET me` с `X-Msl-User: telegram:<id>`:
   - `200` — игрок уже привязан, показываем меню;
   - `401 not_linked` — новый: спрашиваем логин/пароль.
     - есть аккаунт на сайте → `POST accounts/link` (логин+пароль или код с сайта);
     - нет → `POST accounts/register` (логин, пароль, ник).
3. Дальше `/me`, `/tournaments`, `/apply`, `/matches` — с тем же `X-Msl-User`.

### Telegram: привязка кодом

1. Игрок на сайте: «Привязать Telegram» → код.
2. Бот: `POST accounts/link {"provider":"telegram","externalId":"<id>","code":"<код>"}`.
3. Ответ `ok` → `users.tg_chat` выставлен, напоминания лиги идут в этот чат.

### Discord: слэш-команда

1. Interaction → `interaction.user.id` (snowflake) и `username`.
2. `provider=discord`, `externalId=<snowflake>`, дальше как в Telegram.
3. Отвечайте в interaction в течение 3 секунд, запрос к API держите в фоне
   (deferred response).

### Регистрация команды в турнире

1. `GET tournaments` → выбрать `registrationOpen: true`.
2. `POST applications` (kind=team, tournamentId, team, players, captain, discord).
3. `approved` → показать `url` турнира; `pending` → «заявка у организатора».

## 11. Безопасность

- Токен — секрет уровня сервера: он позволяет действовать от имени любой привязанной
  личности. Не логируйте заголовок `Authorization`, не кладите его в клиентские
  приложения и в репозиторий.
- Отзыв токена действует сразу (каждый запрос проверяет `revoked_at`).
- Пароли принимаются только по HTTPS и хранятся на сайте через `password_hash`.
- Заявки и регистрация проходят те же проверки, что на сайте: honeypot-поле
  `website`, лимиты, автоприём с валидацией названий и мест в турнире.
- Бот не может читать чужие заявки: `GET applications/application` фильтруются по
  привязанному `user_id`.

## 12. Версионирование

- `v1` — стабильный контракт. Добавление полей в ответы не считается ломающим.
- Новые эндпоинты появляются внутри `v1` только как дополнение.
- Удаление/смена смысла полей — только в `bot/v2/...`; `v1` продолжает работать,
  пока организатор не отзовёт токены.
