# Order Management API

REST API-сервис для управления заказами интернет-магазина автозапчастей.

**Стек:** PHP 8.4, Laravel 12, MySQL 8.4, Redis 7, Docker

---

## Быстрый старт

### 1. Клонировать и подготовить окружение

```bash
cp .env.example .env
```

При необходимости отредактируйте `.env`. Значения по умолчанию работают с Docker без изменений.

### 2. Поднять контейнеры

```bash
docker compose up -d --build
```

Запускаются контейнеры:
- `app` — PHP-FPM 8.4 (Laravel-приложение)
- `nginx` — веб-сервер на порту **8080**
- `mysql` — MySQL 8.4
- `redis` — Redis 7 (кэш + очередь)
- `queue` — воркер очереди Laravel

### 3. Сгенерировать ключ приложения

```bash
docker compose exec app php artisan key:generate
```

### 4. Накатить миграции

```bash
docker compose exec app php artisan migrate
```

### 5. Заполнить тестовыми данными (товары + клиенты)

```bash
docker compose exec app php artisan db:seed
```

API доступно по адресу **http://localhost:8080/api/v1/**

---

## Запуск тестов

Тесты используют SQLite in-memory — дополнительная настройка не нужна.

```bash
docker compose exec app php artisan test
# или
docker compose exec app vendor/bin/pest
```

---

## Очередь

Контейнер `queue` стартует автоматически и обрабатывает задания через Redis.

Просмотр логов воркера:
```bash
docker compose logs -f queue
```

Перезапуск воркера (например, после изменения кода):
```bash
docker compose restart queue
```

---

## OpenAPI-документация

Полная спецификация API находится в файле [`openapi.yaml`](./openapi.yaml) (OpenAPI 3.0).

Открыть в браузере можно через [Swagger Editor](https://editor.swagger.io/) — просто вставьте содержимое файла.

Или запустить локально через Docker:
```bash
docker run -p 8081:8080 -e SWAGGER_JSON=/spec/openapi.yaml \
  -v $(pwd)/openapi.yaml:/spec/openapi.yaml swaggerapi/swagger-ui
```
Swagger UI будет доступен на **http://localhost:8081**

---

## Справочник API

Базовый URL: `http://localhost:8080/api/v1`

Все ответы в формате JSON. Ошибки возвращаются в едином формате:
```json
{
  "message": "Описание ошибки.",
  "errors": { "field": ["Сообщение валидации"] }
}
```

### Товары

#### `GET /products`

Список товаров с фильтрацией и пагинацией.

**Query-параметры:**

| Параметр   | Тип    | Описание                             |
|------------|--------|--------------------------------------|
| `category` | string | Фильтр по категории                  |
| `search`   | string | Поиск по названию или артикулу (SKU) |
| `page`     | int    | Номер страницы (по умолчанию: 1)     |

**Пример запроса:**
```bash
curl "http://localhost:8080/api/v1/products?category=engine&search=oil"
```

**Ответ `200`:**
```json
{
  "data": [
    {
      "id": 1,
      "name": "Oil Filter OEM",
      "sku": "ENG-0001-OF",
      "price": 12.99,
      "stock_quantity": 150,
      "category": "engine"
    }
  ],
  "links": { "...": "..." },
  "meta": { "current_page": 1, "total": 1, "...": "..." }
}
```

---

### Заказы

#### `POST /orders`

Создать новый заказ. Проверяет наличие товаров на складе и атомарно списывает остатки.

**Rate limit:** 10 запросов в минуту с одного IP.

**Тело запроса:**
```json
{
  "customer_id": 1,
  "items": [
    { "product_id": 1, "quantity": 2 },
    { "product_id": 3, "quantity": 1 }
  ]
}
```

**Ответ `201`:**
```json
{
  "id": 1,
  "status": "new",
  "total_amount": 138.97,
  "confirmed_at": null,
  "shipped_at": null,
  "created_at": "2025-01-01T12:00:00+00:00",
  "customer": { "id": 1, "name": "Ivan Petrov", "email": "ivan@example.com", "phone": "+7-900-111-22-33" },
  "items": [
    {
      "id": 1,
      "product": { "id": 1, "name": "Oil Filter OEM", "sku": "ENG-0001-OF", "...": "..." },
      "quantity": 2,
      "unit_price": 12.99,
      "total_price": 25.98
    }
  ]
}
```

**Ошибки:**
- `422` — ошибка валидации или недостаточно товара на складе
- `429` — превышен лимит запросов

---

#### `GET /orders`

Список заказов с фильтрами. Без N+1 (eager loading customer + items + product).

**Query-параметры:**

| Параметр      | Тип    | Описание                            |
|---------------|--------|-------------------------------------|
| `status`      | string | Фильтр по статусу                   |
| `customer_id` | int    | Фильтр по клиенту                   |
| `date_from`   | date   | Заказы с даты (ГГГГ-ММ-ДД)         |
| `date_to`     | date   | Заказы по дату (ГГГГ-ММ-ДД)        |
| `page`        | int    | Номер страницы                      |

**Пример:**
```bash
curl "http://localhost:8080/api/v1/orders?status=confirmed&date_from=2025-01-01"
```

---

#### `GET /orders/{id}`

Получить детали заказа.

**Ответ `200`:** объект заказа (та же структура, что у POST)

**Ответ `404`:** заказ не найден

---

#### `PATCH /orders/{id}/status`

Сменить статус заказа с валидацией допустимых переходов.

**Допустимые переходы:**
```
new → confirmed → processing → shipped → completed
new → cancelled
confirmed → cancelled
```

**Тело запроса:**
```json
{ "status": "confirmed" }
```

**Ответ `200`:** обновлённый объект заказа

**Ошибки:**
- `422` — недопустимый переход или неизвестный статус
- `404` — заказ не найден

---

## Архитектура

```
app/
├── DTO/                    # Data Transfer Objects (CreateOrderDTO)
├── Enums/                  # OrderStatus, ExportStatus
├── Events/                 # OrderStatusChanged
├── Exceptions/             # InsufficientStockException, InvalidStatusTransitionException
├── Http/
│   ├── Controllers/Api/V1/ # ProductController, OrderController
│   ├── Requests/           # CreateOrderRequest, UpdateOrderStatusRequest
│   └── Resources/          # OrderResource, ProductResource и др.
├── Jobs/                   # ExportOrderJob (3 попытки, очередь Redis)
├── Listeners/              # DispatchOrderExportOnConfirmed
├── Models/                 # Product, Customer, Order, OrderItem, OrderExport
├── Providers/              # AppServiceProvider (rate limiters, подписка на события)
└── Services/               # OrderService (бизнес-логика)
```

**Ключевые решения:**

- **Service Layer** — `OrderService` содержит всю бизнес-логику. Контроллеры тонкие и отвечают только за HTTP-слой.
- **DTO** — `CreateOrderDTO` переносит валидированные данные из контроллера в сервис.
- **Event/Listener** — событие `OrderStatusChanged` развязывает смену статуса и диспетчеризацию джобы. Упрощает тестирование и расширение.
- **Транзакция** — создание заказа выполняется в `DB::transaction` с `lockForUpdate()` для защиты от гонок при одновременных запросах.
- **Нет N+1** — `GET /orders` использует `with(['customer', 'items.product'])`.
- **Redis-кэш** — список товаров кэшируется с тег-инвалидацией (TTL 5 минут).
- **order_exports** — отдельная таблица отслеживает статус экспорта, количество попыток и сообщение об ошибке для каждого заказа.
