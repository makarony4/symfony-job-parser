# Як розгорнуто проєкт

Цей документ описує, що вже зроблено для інфраструктури і які конфіги Symfony змінено відносно дефолтних. Він пояснює, *чому* все влаштовано саме так. Команди для щоденної роботи описані в [README](../README.md).

---

## 1. Загальна схема

```
                 ┌──────────── host (macOS) ────────────┐
 browser/curl ──►│ :80     nginx ──fastcgi:9000──► php  │
                 │                                 │    │
                 │ :5432   database (Postgres 17) ◄┤    │
                 │                                 │    │
                 │ :15672  rabbitmq (UI) ◄── amqp ─┤    │
                 │                         ▲            │
                 │              worker ────┘ (messenger:consume async)
                 └──────────────────────────────────────┘
```

* `php` і `worker` — **один і той самий образ** (`symfony-reminder/php:dev`) з однаковим кодом (bind mount `./app`). Різниця тільки в команді: `php` запускає FPM, а `worker` запускає `messenger:consume`.
* Nginx віддає статику з `app/public` і передає всі інші запити в `index.php` через FastCGI.
* Код монтується з хоста, тому зміни видно одразу без перезбірки. Виняток — worker: це довгоживучий процес, і новий код він підхоплює тільки після `make worker-restart`.

---

## 2. Файли інфраструктури (корінь проєкту)

### `docker/php/Dockerfile`
* База — `php:8.4-fpm-alpine`.
* Розширення ставляться через `mlocati/php-extension-installer`. Він сам підтягує системні бібліотеки, наприклад `rabbitmq-c` для `amqp`, і прибирає build-залежності.
  * `intl` — потрібен Symfony (локалі, Validator).
  * `pdo_pgsql` — Doctrine ↔ Postgres.
  * `amqp` — Messenger ↔ RabbitMQ.
  * `opcache`, `apcu` — продуктивність і кеш.
  * `zip` — Composer.
  * `xdebug` — дебаг, за замовчуванням вимкнений (`XDEBUG_MODE=off`).
* Composer копіюється з офіційного образу `composer:2`.
* **Symfony CLI** (`symfony`) — бінарник з офіційних релізів GitHub під архітектуру образу (`TARGETARCH`). Дає `symfony console`, `symfony check:security`, `symfony check:requirements`.
* Також стоять `git`, `unzip`, `curl`, `bash` і `bash-completion`.

### `docker/php/bashrc`
Копіюється в `/root/.bashrc` і підключається при `make sh`:
* alias `sf` = `php bin/console`;
* Tab-автодоповнення для `bin/console` і `sf` (генерується через `bin/console completion bash`);
* коротший prompt.

### `docker/php/php.ini`
`memory_limit=512M`, таймзона `Europe/Kyiv`, OPcache з `revalidate_freq=0` (у dev зміни видно одразу) і налаштування Xdebug (`client_host=host.docker.internal`, порт 9003).

### `docker/nginx/default.conf`
Стандартний конфіг для Symfony: `try_files $uri /index.php`, FastCGI на `php:9000`, прямий виклик будь-якого іншого `.php` віддає 404.

### `compose.yaml`
* Спільна частина `php` і `worker` винесена в YAML-якір `x-php` (`&php` / `<<: *php`).
* **Змінні середовища задані тут** (`DATABASE_URL`, `MESSENGER_TRANSPORT_DSN`, `APP_ENV`, `XDEBUG_MODE`). Справжні env-змінні контейнера мають пріоритет над `app/.env`, тому головне джерело правди — `compose.yaml`.
* `php` і `worker` стартують тільки після того, як `database` і `rabbitmq` пройдуть healthcheck (`depends_on: condition: service_healthy`).
* У `worker` стоїть `restart: unless-stopped`, а `--time-limit=3600 --memory-limit=256M` змушують його періодично перезапускатися. Це стандартний захист від витоків пам'яті в довгоживучих PHP-процесах.
* Дані Postgres і RabbitMQ зберігаються в named volumes `db_data` і `rabbitmq_data`. Вони переживають `make down`, а видаляються тільки через `make down-v`.
* Усі порти й паролі можна перевизначити через `.env` у корені:

  | Змінна | Дефолт |
  |---|---|
  | `HTTP_PORT` | **80** |
  | `DB_PORT` | 5432 |
  | `RABBITMQ_UI_PORT` | 15672 |
  | `DB_NAME` / `DB_USER` / `DB_PASSWORD` | app / app / app |
  | `RABBITMQ_USER` / `RABBITMQ_PASSWORD` | app / app |

### `Makefile`
Обгортка над `docker compose` і `bin/console`, щоб не набирати довгі команди. Самодокументований: усі рядки `## опис` виводяться через `make help`. Параметри передаються через змінні: `make console c="..."`, `make composer c="..."`, `make logs s=php`.

### `.gitignore` (корінь)
Ігнорує кореневий `/.env` (локальні порти й паролі) і файли IDE.

---

## 3. Як створено Symfony-проєкт

```bash
docker compose build php
docker compose run --rm --no-deps php composer create-project symfony/skeleton .
# (у контейнері; ./app змонтовано в /var/www/app)

composer require symfony/orm-pack symfony/messenger symfony/amqp-messenger \
  symfony/doctrine-messenger symfony/serializer-pack symfony/validator \
  symfony/http-client symfony/uid
composer require --dev symfony/maker-bundle symfony/test-pack
```

Встановилась **Symfony 8.1**. Використано `skeleton`, а не `webapp`: для REST не потрібні Twig, Asset Mapper і т.п.

| Пакет | Навіщо |
|---|---|
| `orm-pack` | Doctrine ORM + Migrations |
| `messenger` | шина повідомлень і черги |
| `amqp-messenger` | транспорт RabbitMQ |
| `doctrine-messenger` | транспорт у БД (для `failed`) |
| `serializer-pack` | JSON ↔ об'єкти, `#[MapRequestPayload]` |
| `validator` | валідація DTO і сутностей |
| `http-client` | зовнішні API (RSS, AI) |
| `uid` | UUID як id сутностей |
| `maker-bundle` (dev) | генератори `make:entity`, `make:message`, ... |
| `test-pack` (dev) | PHPUnit, BrowserKit, CssSelector |

---

## 4. Що змінено відносно дефолтів Symfony

### `app/.env`
| Змінна | Було (рецепт) | Стало |
|---|---|---|
| `DATABASE_URL` | `postgresql://app:!ChangeMe!@127.0.0.1:5432/app?serverVersion=16...` | `postgresql://app:app@database:5432/app?serverVersion=17&charset=utf8` |
| `MESSENGER_TRANSPORT_DSN` | `doctrine://default?auto_setup=0` | `amqp://app:app@rabbitmq:5672/%2f/messages` |

Хост тепер — ім'я сервісу в Docker-мережі (`database`, `rabbitmq`), а не `127.0.0.1`. У контейнерах ці значення все одно перекриваються змінними з `compose.yaml`, а тут вони продубльовані для узгодженості.

### `app/config/packages/messenger.yaml`
Рецепт створив усе закоментованим, крім `sync`. Тепер:
* **`async`** — RabbitMQ (`MESSENGER_TRANSPORT_DSN`), ретраї `max_retries: 3`, `delay: 1000`, `multiplier: 2`, тобто паузи 1s → 2s → 4s.
* **`failed`** — `doctrine://default?queue_name=failed`. Сюди потрапляють повідомлення після всіх ретраїв: `make failed`, `make failed-retry`. Таблиця `messenger_messages` створюється автоматично при першому записі.
* **`failure_transport: failed`** — увімкнено.
* **`sync`** — залишено для дебагу.
* **`when@test`** — `async` підмінено на `in-memory://`, щоб тести не залежали від RabbitMQ.
* `routing` порожній. Ти заповниш його, коли з'являться перші повідомлення.

Черга `messages` в RabbitMQ створюється автоматично (`auto_setup`) при старті worker-а.

### Видалено `app/compose.yaml` і `app/compose.override.yaml`
Їх створив рецепт `doctrine/doctrine-bundle`, і вони дублювали Postgres із кореневого `compose.yaml`.

### Додано `app/src/Controller/Api/HealthController.php`
`GET /api/health` робить `SELECT 1` у БД і повертає JSON. Це smoke-test того, що nginx → php → postgres працюють. Його можна видалити або розширити (перевірка RabbitMQ).

---

## 5. Перевірено

* `make init` / `make up` — усі 5 контейнерів у статусі `Up`, `database` і `rabbitmq` у статусі `healthy`.
* `curl localhost/api/health` → `{"status":"ok","database":true,...}`.
* Worker підключився до RabbitMQ, черга `messages` видна в UI.
* `make migrate` і `make test` проходять (міграцій і тестів поки немає).

## 6. Відомі нюанси

* **Linux-хост.** Контейнер працює від root, тому файли, згенеровані через `make console c="make:..."`, на Linux будуть належати root. На macOS (Docker Desktop) проблеми немає. Якщо колись знадобиться Linux, треба додати користувача з `UID` хоста в Dockerfile.
* **Порт 80** має бути вільним. Якщо щось його займає, вистачить `HTTP_PORT=8088` у кореневому `.env`.
