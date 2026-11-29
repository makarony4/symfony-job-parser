# План: JobMatch — AI-підбір вакансій

REST API, яке збирає вакансії з різних джерел, оцінює через LLM, наскільки вакансія підходить під твій профіль і CV, генерує супровідний лист і адаптує CV під конкретну вакансію.

**Принцип роботи:** код пишеш ти. Тут для кожного етапу описано мету, що зробити, підказки (класи й атрибути Symfony, на які варто подивитись) і критерій «готово». Якщо застрягнеш — питай, розберемо конкретне місце.

Відмічай прогрес прямо в цьому файлі: `- [ ]` → `- [x]`.

---

## Карта етапів

| # | Етап | Головна тема Symfony |
|---|---|---|
| 0 | Підготовка | git, інструменти якості |
| 1 | Вакансії та профіль: CRUD | Doctrine, Serializer, Validator, DTO |
| 2 | Конвенції API і тести | помилки, пагінація, WebTestCase |
| 3 | Імпорт вакансій через чергу | Messenger, HttpClient, Scheduler, tagged services |
| 4 | AI-оцінка відповідності | зовнішнє API, асинхронна обробка, ретраї |
| 5 | Супровідний лист | повторне використання AI-шару, статуси задач |
| 6 | CV: завантаження і адаптація | завантаження файлів, витяг тексту |
| 7 | Python-сервіс для парсингу | обмін повідомленнями PHP ↔ Python через RabbitMQ |
| 8 | Безпека і полірування | Security (токени), OpenAPI, CI |

Етапи 0–4 дають мінімальний робочий продукт. Решту можна робити в будь-якому порядку.

---

## Доменна модель (ціль)

```
Profile 1───* Cv
   │
   └──* MatchResult *───1 Vacancy *───1 Source
             │
             └──* CoverLetter
             └──* TailoredCv
```

| Сутність | Ключові поля |
|---|---|
| `Source` | `type` (enum: `dou_rss`, `djinni_rss`, `remotive_api`, ...), `name`, `config` (json: url, категорія), `enabled`, `lastFetchedAt` |
| `Vacancy` | `source`, `externalId`, `title`, `company` (nullable), `url`, `description`, `location`, `remote`, `salaryFrom/To`, `currency`, `publishedAt` · **unique (`source`, `externalId`)** |
| `Profile` | `name`, `title` (напр. «PHP Developer»), `skills` (json), `experienceYears`, `preferences` (json: remote, мін. зарплата, стоп-слова) |
| `Cv` | `profile`, `originalFilename`, `text` (витягнутий текст), `isPrimary` |
| `MatchResult` | `vacancy`, `profile`, `status` (enum: `pending/processing/done/failed`), `score` 0–100, `details` (json: сильні сторони, прогалини, висновок), `model`, `error` |
| `CoverLetter` | `matchResult`, `language`, `tone`, `content`, `status` |
| `TailoredCv` | `matchResult`, `cv`, `content` (Markdown), `status` |

Для всіх id використовуй UUID (`symfony/uid`, `#[ORM\Column(type: UuidType::NAME)]`) і `createdAt`/`updatedAt`.

---

## Етап 0. Підготовка

- [x] `git init`, перший коміт (вже є `.gitignore` у корені та в `app/`)
- [x] PHPStan (level 6, розширення symfony/doctrine/phpunit) → `make stan`
- [x] PHP-CS-Fixer (правила `@Symfony`) → `make cs` / `make cs-fix`
- [x] `make qa` = cs + stan + test — запускай перед кожним комітом

**Підказка:** додаючи target у Makefile, пиши коментар `## опис`, тоді він з'явиться в `make help`.

---

## Етап 1. Вакансії та профіль: CRUD

**Мета:** пригадати Doctrine і побудову REST-ендпоінтів «по-сучасному» (DTO + атрибути, без форм).

**Ендпоінти:**
```
GET    /api/vacancies              список (поки без фільтрів)
GET    /api/vacancies/{id}
POST   /api/vacancies              ручне додавання (знадобиться для тестів)
DELETE /api/vacancies/{id}

GET    /api/profiles/{id}
POST   /api/profiles
PATCH  /api/profiles/{id}
```

- [ ] `make console c="make:entity Vacancy"`, потім `Source` (поки без логіки імпорту) і `Profile`
- [ ] PHP-enum для `Source::type` і `MatchResult::status` (`enumType:` у `#[ORM\Column]`)
- [ ] `make migration` → переглянь SQL у `migrations/` → `make migrate`
- [ ] DTO для вхідних даних: `CreateVacancyRequest`, `CreateProfileRequest` з атрибутами Validator
- [ ] Контролери в `src/Controller/Api/`
- [ ] Відповіді через Serializer з групами (`#[Groups(['vacancy:list'])]`, `['vacancy:read']`)

**Підказки:**
* `#[MapRequestPayload] CreateVacancyRequest $dto` — Symfony сам десеріалізує JSON у DTO, провалідує його і поверне 422 з помилками.
* `#[MapEntity]` (або просто type-hint `Vacancy $vacancy` з `{id}` у роуті) — автоматичне завантаження сутності, якщо її немає, буде 404.
* `$this->json($data, 200, [], ['groups' => ['vacancy:read']])`.
* Не віддавай сутність напряму з усіма зв'язками: групи серіалізації рятують від циклічних посилань.
* Перевір роути: `make console c="debug:router"`.

**Готово, коли:** через curl або Postman можна створити профіль і вакансію, отримати їх, а невалідний JSON повертає 422 зі списком полів.

📖 Doctrine ORM, Serializer (groups), «Mapping Request Data to Typed Objects».

---

## Етап 2. Конвенції API і тести

**Мета:** зробити API передбачуваним і покрити його тестами, поки воно маленьке.

- [ ] Пагінація `GET /api/vacancies?page=1&limit=20` → `{ items: [...], total, page, limit }`
- [ ] Фільтри: `?q=symfony&remote=1&minSalary=3000&source=...`
- [ ] Сортування `?sort=-publishedAt`
- [ ] Єдиний формат помилок (404/422/500) у JSON
- [ ] Функціональні тести на ендпоінти етапу 1
- [ ] Окрема тестова БД

**Підказки:**
* `#[MapQueryString] VacancyFilter $filter` — DTO для query-параметрів, валідується так само, як body.
* Фільтри збирай у `VacancyRepository` через QueryBuilder, пагінацію роби через `Doctrine\ORM\Tools\Pagination\Paginator`.
* Помилки: Symfony вже вміє віддавати `application/problem+json` (через `ProblemNormalizer`), якщо запит має `Accept: application/json`. Подивись, що повертається за замовчуванням, і вирішуй, чи потрібен свій `ExceptionListener` (`#[AsEventListener(event: KernelEvents::EXCEPTION)]`).
* Тести: `WebTestCase`, `static::createClient()`, `$client->jsonRequest('POST', ...)`.
* Тестова БД: Doctrine у `when@test` додає суфікс `_test` до назви БД. Створи її: `make console c="doctrine:database:create --env=test"` і накати міграції з `--env=test`. Для ізоляції тестів подивись `dama/doctrine-test-bundle` (кожен тест у транзакції).

**Готово, коли:** `make test` зелений, список вакансій фільтрується і пагінується.

---

## Етап 3. Імпорт вакансій через чергу

**Мета:** головна частина про черги. Імпорт іде у фоні, за розкладом, з ретраями і без дублікатів.

**Джерела для старту** (легальні, без обходу захисту):
* **DOU** — RSS-стрічки вакансій за категоріями (на jobs.dou.ua є посилання на RSS у фільтрах).
* **Djinni** — RSS `https://djinni.co/jobs/rss/?primary_keyword=PHP` (фільтр — той самий `primary_keyword`, що в URL пошуку на сайті). ~25 останніх вакансій на запит.
  * в `<item>` є тільки `title`, `link`, `guid`, `description` (HTML, повний текст), `pubDate`, `category`;
  * **немає окремих полів** компанії, зарплати, локації та remote, тому вони nullable у `Vacancy`;
  * `externalId` — число з URL: `/jobs/860126-php-developer/` → `860126`;
  * компанію, зарплату і формат роботи можна витягнути з `description` через LLM на етапі 4 (задача `EnrichVacancy`) — хороша вправа на «extraction»;
  * `robots.txt` дозволяє `/jobs/`, але не смикай стрічку частіше ніж раз на годину-дві.
* **Remotive** — публічне JSON API віддалених вакансій.
* **Arbeitnow** — публічне JSON API.

**Потік:**
```
POST /api/sources/{id}/fetch ──► 202 Accepted
          │ dispatch(FetchSourceVacancies(sourceId))
          ▼
     [async] FetchSourceVacanciesHandler
          │ provider = registry.get(source.type)
          │ foreach provider.fetch(source) as dto
          ▼
     upsert Vacancy (за source+externalId)
          │ для нових → dispatch(ScoreVacancy(...))   ← з'явиться на етапі 4
```

- [ ] `VacancyProviderInterface` з методами `supports(SourceType): bool` і `fetch(Source): iterable<VacancyDto>`
- [ ] `DouRssProvider`, `DjinniRssProvider`, `RemotiveProvider`
- [ ] Спільну логіку парсингу RSS винеси в абстрактний клас або окремий `RssParser`, бо DOU і Djinni відрізняються лише деталями
- [ ] `VacancyProviderRegistry`, який отримує всі провайдери
- [ ] Message `FetchSourceVacancies` + Handler (`make console c="make:message"`)
- [ ] Routing `'App\Message\FetchSourceVacancies': async` у `messenger.yaml`
- [ ] Ендпоінти `GET/POST /api/sources`, `POST /api/sources/{id}/fetch` → `202`
- [ ] Ідемпотентність: повторний імпорт не створює дублікатів
- [ ] Розклад: кожне активне джерело імпортується раз на N годин
- [ ] Тести з підмінним HTTP-клієнтом

**Підказки:**
* **Tagged services:** `#[AutoconfigureTag('app.vacancy_provider')]` на інтерфейсі + `#[AutowireIterator('app.vacancy_provider')] iterable $providers` у реєстрі. Новий провайдер = новий клас, нічого не треба реєструвати.
* **HttpClient:** scoped client у `config/packages/framework.yaml` (`http_client.scoped_clients`) з `base_uri` і таймаутом. Для ретраїв на 5xx подивись `retry_failed` (RetryableHttpClient).
* **RSS:** `simplexml_load_string()` або `symfony/dom-crawler`. Опис вакансії очищай від HTML (`strip_tags` або `symfony/html-sanitizer`).
* **Повідомлення мають бути маленькими:** передавай `sourceId`, а не сутність. Handler сам дістане свіжі дані з БД.
* **Помилки в handler-і:**
  * звичайний виняток → ретрай згідно з `retry_strategy`;
  * `UnrecoverableMessageHandlingException` → одразу в `failed` (наприклад, джерело видалене);
  * `RecoverableMessageHandlingException` → ретрай завжди.
* **Upsert:** знайти за `(source, externalId)` → оновити або створити. Unique constraint у БД страхує від гонок. Подумай, що робити з `UniqueConstraintViolationException`.
* **Scheduler:** `make composer c="require symfony/scheduler"`. Клас з `#[AsSchedule]`, `RecurringMessage::every('6 hours', new FetchAllSources())`. Повідомлення розкладу йдуть у транспорт `scheduler_default`, тому в `compose.yaml` треба змінити команду worker-а: `messenger:consume async scheduler_default`.
* **Захист від паралельного імпорту одного джерела:** `symfony/lock`.
* **Тести:** `MockHttpClient` + `MockResponse` з фікстурою RSS або JSON у `tests/fixtures/`.
* Дивись, що відбувається: `make worker-logs` і RabbitMQ UI (http://localhost:15672 → Queues).

**Готово, коли:** `POST /api/sources/{id}/fetch` одразу повертає 202, а за кілька секунд у `GET /api/vacancies` з'являються вакансії. Повторний запуск не створює дублікатів, вакансії оновлюються самі за розкладом.

📖 Messenger (retries, failed messages), HTTP Client (testing), Scheduler, «Service Subscribers & Locators / tagged iterators».

---

## Етап 4. AI-оцінка відповідності

**Мета:** інтеграція з LLM API, довгі задачі у фоні, контроль вартості.

**Потік (асинхронний REST-патерн):**
```
POST /api/vacancies/{id}/matches  {profileId}
   ──► 202 Accepted, Location: /api/matches/{matchId}, body: {id, status: "pending"}
GET  /api/matches/{matchId}
   ──► {status: "processing"} ... {status: "done", score: 78, details: {...}}
GET  /api/profiles/{id}/matches?minScore=70   ← «покажи найкращі вакансії для мене»
```

- [ ] `AiClientInterface` (наприклад `complete(string $system, string $prompt, array $jsonSchema): array`)
- [ ] Реалізація через `HttpClient` (без SDK, щоб розібратись, як влаштовано API). Наприклад, Anthropic Messages API: `POST https://api.anthropic.com/v1/messages`, заголовки `x-api-key`, `anthropic-version`.
- [ ] `MatchScorer`: формує промпт (профіль + CV + вакансія) і парсить відповідь у DTO
- [ ] Сутність `MatchResult` + Message `ScoreVacancy(matchResultId)` + Handler
- [ ] Статуси `pending → processing → done | failed`, текст помилки зберігається в `error`
- [ ] Автоматична оцінка нових вакансій після імпорту (з етапу 3)
- [ ] `EnrichVacancy`: для вакансій без компанії, зарплати чи локації (Djinni) витягнути ці поля з опису через LLM
- [ ] Префільтр без AI: стоп-слова, локація, мінімальна зарплата. Не плати за явно нерелевантне.
- [ ] Не оцінювати повторно ту саму пару (vacancy, profile), якщо нічого не змінилось

**Підказки:**
* **Ключ API** не клади в `.env`, бо він у git. Використай `app/.env.local` (ігнорується) або `make console c="secrets:set AI_API_KEY"`.
* Модель винеси в env (`AI_MODEL`): для масової оцінки бери дешеву й швидку модель, для листів і CV — сильнішу.
* **Структурована відповідь:** проси JSON за схемою (`score`, `strengths[]`, `gaps[]`, `summary`). Найнадійніше примусити модель викликати «інструмент» з `input_schema` (tool use), тоді відповідь гарантовано буде валідним JSON за схемою. Після цього провалідуй DTO через Validator.
* **Rate limit / 429 від API:** кидай `RecoverableMessageHandlingException`. Для обмеження власної частоти запитів є `symfony/rate-limiter`.
* **Невалідна відповідь** — це не привід для нескінченних ретраїв. Після N спроб став статус `failed`.
* Розглянь окремий транспорт `ai` (окрема черга RabbitMQ) з іншою `retry_strategy` і окремим worker-ом. Так повільні AI-задачі не блокуватимуть імпорт.
* **Тести:** `AiClientInterface` легко підмінити фейком у `config/services_test.yaml` або через `static::getContainer()->set(...)`.

**Готово, коли:** після імпорту нові вакансії самі отримують оцінку, а `GET /api/profiles/{id}/matches?minScore=70` повертає відсортований список з поясненням, чому вакансія підходить і чого бракує.

---

## Етап 5. Супровідний лист

**Мета:** повторно використати AI-шар і закріпити асинхронний патерн.

```
POST /api/matches/{id}/cover-letters  {language: "en", tone: "formal", extraNotes: "..."}  → 202
GET  /api/cover-letters/{id}
GET  /api/matches/{id}/cover-letters    ← усі версії
```

- [ ] Сутність `CoverLetter`, Message `GenerateCoverLetter` + Handler
- [ ] Промпт використовує `MatchResult.details`: акцент на сильні сторони, чесно про прогалини
- [ ] Кілька версій на один match (перегенерація з іншим тоном)
- [ ] (опційно) `PATCH` для ручного редагування тексту

**Підказка:** промпти — це теж код. Винеси їх у шаблони (`templates/prompts/*.txt.twig` через `symfony/twig-bundle` або просто PHP-класи), а не тримай рядками в handler-і.

---

## Етап 6. CV: завантаження і адаптація

**Мета:** робота з файлами, найскладніша з AI-частин.

```
POST /api/profiles/{id}/cvs           multipart/form-data, file=cv.pdf  → 201
POST /api/matches/{id}/tailored-cvs   → 202
GET  /api/tailored-cvs/{id}           → Markdown
```

- [ ] Завантаження PDF або DOCX, валідація (`#[Assert\File(mimeTypes: [...], maxSize: '5M')]`)
- [ ] Витяг тексту: у PHP подивись `smalot/pdfparser`, або винеси це в Python-сервіс (етап 7)
- [ ] `TailoredCv` у **Markdown**: переставити акценти, підняти релевантний досвід, переписати summary. **Не вигадувати досвід** — пропиши це в промпті жорстко.
- [ ] (опційно) рендер Markdown → PDF (окремий контейнер Gotenberg або WeasyPrint у Python)

**Підказки:**
* `#[MapUploadedFile] UploadedFile $file` — атрибут для файлів, аналог `MapRequestPayload`.
* Файли зберігай поза `public/`, наприклад у `var/uploads/`, або через `league/flysystem-bundle`. Так легко перейти на S3.

---

## Етап 7. Python-сервіс для парсингу

**Мета:** обмін повідомленнями між різними мовами через RabbitMQ, вихід за межі «тільки PHP».

**Коли потрібен:** сайти без RSS/API, або сторінки, які рендеряться через JS (потрібен headless-браузер), або витяг тексту з PDF/DOCX.

```
Symfony ──[scrape_requests]──► python-scraper (Playwright/BeautifulSoup)
   ▲                                 │
   └──────[scraped_vacancies]────────┘   JSON
   worker: ImportScrapedVacancyHandler
```

- [ ] Папка `scraper/` поруч з `app/`: `Dockerfile` (Python 3.12+), `pyproject.toml`
- [ ] Сервіс `scraper` у `compose.yaml`, targets `make scraper-logs`, `make scraper-sh`
- [ ] Python-consumer (`aio-pika` або `pika`), валідація повідомлень через `pydantic`
- [ ] Symfony → Python: повідомлення у **JSON**, а не в PHP-serialize
- [ ] Python → Symfony: власний transport serializer, який перетворює «чужий» JSON у PHP-повідомлення
- [ ] Новий `SourceType::Scraped`, і провайдер з етапу 3 просто відправляє запит у Python

**Підказки:**
* За замовчуванням Messenger серіалізує повідомлення через `serialize()`, і Python їх не прочитає. Для транспорту, який читає Python, вкажи `serializer: messenger.transport.symfony_serializer`. Тоді тіло буде JSON, а клас повідомлення піде в заголовок `type`.
* Для зворотного напрямку напиши клас, що реалізує `Symfony\Component\Messenger\Transport\Serialization\SerializerInterface` (`decode()` перетворює JSON у `new ScrapedVacancy(...)`), і вкажи його в `serializer:` транспорту `scraped_vacancies`.
* Контракт повідомлень (JSON Schema або просто опис полів) зафіксуй у `docs/messages.md`. Це API між двома сервісами.
* Поважай `robots.txt` і правила сайтів, став затримки між запитами.

**Готово, коли:** джерело типу `scraped` проходить увесь ланцюжок до оцінки AI так само, як RSS-джерело.

---

## Етап 8. Безпека і полірування

- [ ] Користувачі й автентифікація за API-токеном: `symfony/security-bundle`, firewall з `access_token` + свій `AccessTokenHandlerInterface`
- [ ] Профілі, CV і матчі належать користувачу. Доступ перевіряй через Voter (`#[IsGranted('view', 'profile')]`).
- [ ] Rate limiting на дорогі ендпоінти (генерація листів і CV)
- [ ] OpenAPI-документація: `nelmio/api-doc-bundle`
- [ ] Healthcheck розширити: перевіряти також RabbitMQ
- [ ] CI (GitHub Actions): PHPStan + тести з Postgres у services
- [ ] (опційно) Webhook або Telegram-бот: «знайдено вакансію з оцінкою ≥ 85»

---

## Що пригадаєш по ходу (чек-лист Symfony)

- [ ] Doctrine: сутності, зв'язки, міграції, QueryBuilder, репозиторії
- [ ] Контролери: атрибути роутингу, `MapRequestPayload`, `MapQueryString`, `MapEntity`, `MapUploadedFile`
- [ ] Serializer: групи, нормалізатори, контекст
- [ ] Validator: атрибути, власні constraints
- [ ] DI: autowiring, tagged services, `#[Autowire]`, env-параметри, secrets
- [ ] Messenger: повідомлення, handler-и, routing, транспорти, ретраї, failed, serializers
- [ ] Scheduler, Lock, RateLimiter
- [ ] HttpClient: scoped clients, ретраї, MockHttpClient
- [ ] Events: kernel events, Doctrine listeners
- [ ] Security: firewalls, access tokens, Voters
- [ ] Тестування: unit, functional (WebTestCase), тестова БД
