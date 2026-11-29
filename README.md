# symfony-reminder

Навчальний REST-проєкт на Symfony, щоб пригадати фреймворк: Doctrine, Messenger (черги через RabbitMQ), Serializer/Validator і HTTP Client для зовнішніх API.

📋 **[docs/PLAN.md](docs/PLAN.md)** — план розробки по етапах
🛠 **[docs/SETUP.md](docs/SETUP.md)** — як розгорнуто середовище і що змінено в конфігах

## Стек

| Сервіс     | Що це                                         | Доступ                          |
|------------|-----------------------------------------------|---------------------------------|
| `php`      | PHP 8.4-FPM + Composer + Xdebug               | `make sh`                       |
| `nginx`    | Веб-сервер                                    | http://localhost           |
| `worker`   | `messenger:consume async`, обробляє черги     | `make worker-logs`              |
| `database` | PostgreSQL 17                                 | `localhost:5432`, app / app     |
| `rabbitmq` | RabbitMQ 4 + Management UI                    | http://localhost:15672, app / app |

Symfony **8.1** лежить у `app/`. Docker-конфіги лежать у `docker/`, у корені є `compose.yaml` і `Makefile`.

## Швидкий старт

```bash
make init          # build + up + composer install + міграції
curl localhost/api/health
```

Перевизначити порти чи паролі можна у файлі `.env` у корені (він не потрапляє в git):

```dotenv
HTTP_PORT=8000
DB_PORT=5433
```

## Команди

`make` або `make help` показує всі команди. Основні:

```bash
make up / down / restart / ps
make logs                        # усі логи;  make logs s=nginx — тільки один сервіс
make sh                          # bash у php-контейнері

make composer c="require symfony/uid"
make console c="debug:router"
make cc                          # cache:clear

make migration                   # make:migration
make migrate
make db-reset

make worker-restart              # ОБОВ'ЯЗКОВО після зміни коду handler-ів
make worker-logs
make failed / failed-retry       # повідомлення, що впали

make test

make stan                        # PHPStan
make cs / cs-fix                 # code style: перевірити / виправити
make qa                          # cs + stan + test
```

### Перевірити поведінку як у prod

```bash
make up-prod     # APP_ENV=prod, APP_DEBUG=0: помилки без деталей, як побачить клієнт
make up          # повернутись у dev
```

У prod код кешується: після змін у коді треба ще раз викликати `make up-prod` (він робить `cache:clear`).

### Робота всередині контейнера

Інтерактивні команди (особливо `make:*`) зручніше запускати прямо в контейнері:

```bash
make sh
php:/var/www/app$ sf make:entity Source --with-uuid     # sf = php bin/console
php:/var/www/app$ sf deb<Tab>                            # Tab доповнює команди й опції
php:/var/www/app$ symfony console debug:router           # Symfony CLI теж є
php:/var/www/app$ symfony check:security                 # або make security з хоста
```

Генератори (maker-bundle) теж запускаються через `make console`:

```bash
make console c="make:entity"
make console c="make:controller Api/VacancyController"
make console c="make:message"     # Message + Handler
```

## Як влаштовані черги

```
HTTP request ──► Controller ──► MessageBus::dispatch(new SomeMessage)
                                        │
                                        ▼  routing у config/packages/messenger.yaml
                                 RabbitMQ (черга "messages")
                                        │
                                        ▼
                            worker: #[AsMessageHandler] SomeMessageHandler
                                        │ виняток → 3 ретраї (1s, 2s, 4s)
                                        ▼
                            transport "failed" (таблиця messenger_messages)
```

* Транспорти налаштовані в `app/config/packages/messenger.yaml`: `async` (RabbitMQ), `failed` (Doctrine) і `sync`.
* Щоб повідомлення пішло в чергу, додай його в `routing`, наприклад `'App\Message\FetchVacancy': async`. Без routing воно обробиться синхронно в тому ж запиті.
* Worker — довгоживучий процес. Новий код він підхопить тільки після `make worker-restart`.
* У тестах `async` підмінено на `in-memory://`.

## Xdebug

За замовчуванням вимкнений. Щоб увімкнути:

```bash
XDEBUG_MODE=debug make up
```

У PhpStorm: Server `localhost`, path mapping `app/` → `/var/www/app`, порт 9003.

## Структура

```
.
├── Makefile
├── compose.yaml
├── docker/
│   ├── php/      Dockerfile, php.ini
│   └── nginx/    default.conf
└── app/          Symfony-проєкт
    ├── config/
    ├── migrations/
    ├── src/
    │   ├── Controller/Api/HealthController.php   ← smoke-test, можна видалити
    │   ├── Entity/
    │   └── Repository/
    └── tests/
```

## Встановлені пакети

`orm-pack`, `messenger`, `amqp-messenger`, `doctrine-messenger`, `serializer-pack`, `validator`, `http-client`, `uid`, а для dev: `maker-bundle` і `test-pack`.
