#!/bin/bash
set -e

cd "/home/kirill/projects/test task"

git init
git config user.email "dev@example.com"
git config user.name "Developer"

# Commit 1: project skeleton
git add composer.json .env.example .gitignore artisan phpunit.xml
git add bootstrap/ public/ storage/ config/
git commit -m "chore: init Laravel 12 project skeleton"

# Commit 2: database layer
git add database/
git commit -m "feat(db): add migrations, factories and seeders

- customers, products, orders, order_items, order_exports tables
- indexes on status, customer_id, created_at, category
- product and customer seeders with realistic data"

# Commit 3: domain models and enums
git add app/Models/ app/Enums/
git commit -m "feat(models): add Eloquent models with relationships and scopes

- OrderStatus enum with allowedTransitions() logic
- ExportStatus enum
- Query scopes: byCategory, search, byStatus, byCustomer, inDateRange
- lockForUpdate-ready structure"

# Commit 4: service layer
git add app/DTO/ app/Services/ app/Exceptions/
git commit -m "feat(service): implement OrderService with transaction and DTO

- CreateOrderDTO for typed data transfer
- Atomic stock deduction via DB::transaction + lockForUpdate
- InsufficientStockException, InvalidStatusTransitionException
- Status transition validation via OrderStatus::allowedTransitions()"

# Commit 5: queue
git add app/Events/ app/Listeners/ app/Jobs/
git commit -m "feat(queue): add ExportOrderJob dispatched on order confirmation

- OrderStatusChanged event decouples status change from job dispatch
- ExportOrderJob posts to configurable webhook URL (httpbin.org by default)
- 3 retries with 60s backoff, failed() handler updates order_exports table"

# Commit 6: HTTP layer
git add app/Http/ routes/
git commit -m "feat(api): implement REST API v1 endpoints

- GET /products with category filter, name/sku search, Redis cache
- POST /orders with stock validation, rate limit 10/min per IP
- GET /orders with status/customer/date filters, no N+1
- GET /orders/{id}, PATCH /orders/{id}/status
- Form Requests for validation, Resource classes for responses"

# Commit 7: app wiring
git add app/Providers/
git commit -m "feat(app): wire rate limiters, event listeners and exception handlers

- Named rate limiter create-order (10/min)
- Event::listen for OrderStatusChanged -> DispatchOrderExportOnConfirmed
- JSON error responses for domain exceptions (422)"

# Commit 8: tests
git add tests/
git commit -m "test: add feature tests for all endpoints

- GET /products: pagination, category filter, name/sku search
- POST /orders: success (stock, total, response), insufficient stock rollback,
  validation errors, rate limiting (429 on 11th request)
- GET /orders: pagination, status/customer_id/date_range filters
- GET /orders/{id}: details, 404
- PATCH /orders/{id}/status: all valid transitions, invalid transitions, 404
- ExportOrderJob: success, retry throw, failed() handler, attempts counter"

# Commit 9: docker
git add docker/ docker-compose.yml
git commit -m "feat(docker): add Docker Compose setup with healthchecks

- app (php-fpm 8.4), nginx, mysql 8.4, redis 7, queue worker
- healthchecks on mysql and redis with depends_on conditions
- separate queue container running artisan queue:work"

# Commit 10: docs
git add README.md openapi.yaml
git commit -m "docs: add README with quick start guide and OpenAPI 3.0 spec

- Setup steps: build, migrate, seed, test
- Full API reference in openapi.yaml with request/response examples"

echo ""
echo "=== Git log ==="
git log --oneline
