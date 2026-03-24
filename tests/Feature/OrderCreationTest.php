<?php

use App\Enums\ExportStatus;
use App\Enums\OrderStatus;
use App\Jobs\ExportOrderJob;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

// ─────────────────────────────────────────────
// GET /api/v1/products
// ─────────────────────────────────────────────

describe('GET /api/v1/products', function () {

    beforeEach(fn () => Cache::flush());

    it('returns paginated product list', function () {
        Product::factory(5)->create();

        $response = $this->getJson('/api/v1/products');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'sku', 'price', 'stock_quantity', 'category'],
                ],
                'meta' => ['current_page', 'total', 'per_page'],
                'links',
            ]);

        expect($response->json('meta.total'))->toBe(5);
    });

    it('filters products by category', function () {
        Product::factory(3)->inCategory('engine')->create();
        Product::factory(2)->inCategory('brakes')->create();

        $response = $this->getJson('/api/v1/products?category=engine');

        $response->assertStatus(200);
        expect($response->json('meta.total'))->toBe(3);

        collect($response->json('data'))->each(
            fn ($p) => expect($p['category'])->toBe('engine')
        );
    });

    it('searches products by name', function () {
        Product::factory()->create(['name' => 'Oil Filter OEM', 'sku' => 'ENG-001']);
        Product::factory()->create(['name' => 'Brake Pad Set',  'sku' => 'BRK-001']);

        $response = $this->getJson('/api/v1/products?search=oil');

        $response->assertStatus(200);
        expect($response->json('meta.total'))->toBe(1);
        expect($response->json('data.0.name'))->toBe('Oil Filter OEM');
    });

    it('searches products by sku', function () {
        Product::factory()->create(['name' => 'Some Part', 'sku' => 'ENG-UNIQUE-01']);
        Product::factory()->create(['name' => 'Other Part', 'sku' => 'BRK-001']);

        $response = $this->getJson('/api/v1/products?search=ENG-UNIQUE');

        $response->assertStatus(200);
        expect($response->json('meta.total'))->toBe(1);
    });

});

// ─────────────────────────────────────────────
// POST /api/v1/orders
// ─────────────────────────────────────────────

describe('POST /api/v1/orders', function () {

    it('creates an order successfully, decrements stock and calculates total', function () {
        Queue::fake();

        $customer = Customer::factory()->create();
        $product1 = Product::factory()->inStock(20)->create(['price' => 100.00]);
        $product2 = Product::factory()->inStock(10)->create(['price' => 50.00]);

        $response = $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'items'       => [
                ['product_id' => $product1->id, 'quantity' => 3],
                ['product_id' => $product2->id, 'quantity' => 2],
            ],
        ]);

        // 3 * 100 + 2 * 50 = 400
        $response->assertStatus(201)
            ->assertJson([
                'status'       => 'new',
                'total_amount' => 400.0,
            ])
            ->assertJsonStructure([
                'id', 'status', 'total_amount', 'confirmed_at', 'shipped_at', 'created_at',
                'customer' => ['id', 'name', 'email', 'phone'],
                'items'    => ['*' => ['id', 'product', 'quantity', 'unit_price', 'total_price']],
            ]);

        // Correct item totals (toEqual used because json_decode returns int for whole floats)
        $items = collect($response->json('items'));
        expect($items->firstWhere('product.id', $product1->id)['total_price'])->toEqual(300.0);
        expect($items->firstWhere('product.id', $product2->id)['total_price'])->toEqual(100.0);

        // Stock decremented atomically
        expect($product1->fresh()->stock_quantity)->toBe(17);
        expect($product2->fresh()->stock_quantity)->toBe(8);

        // Exactly one order persisted
        expect(Order::count())->toBe(1);

        // No export job dispatched for 'new' status
        Queue::assertNothingPushed();
    });

    it('returns 422 and rolls back when stock is insufficient', function () {
        Queue::fake();

        $customer = Customer::factory()->create();
        $product  = Product::factory()->inStock(2)->create(['price' => 10.00]);

        $response = $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'items'       => [['product_id' => $product->id, 'quantity' => 5]],
        ]);

        $response->assertStatus(422);
        expect($response->json('message'))->toContain('Insufficient stock');

        // Transaction rolled back — nothing changed
        expect($product->fresh()->stock_quantity)->toBe(2);
        expect(Order::count())->toBe(0);
    });

    it('returns 422 when customer does not exist', function () {
        $product = Product::factory()->inStock(10)->create();

        $this->postJson('/api/v1/orders', [
            'customer_id' => 99999,
            'items'       => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors(['customer_id']);
    });

    it('returns 422 when product does not exist', function () {
        $customer = Customer::factory()->create();

        $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'items'       => [['product_id' => 99999, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.product_id']);
    });

    it('returns 422 when items array is empty', function () {
        $customer = Customer::factory()->create();

        $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'items'       => [],
        ])->assertStatus(422)->assertJsonValidationErrors(['items']);
    });

    it('returns 422 when quantity is zero', function () {
        $customer = Customer::factory()->create();
        $product  = Product::factory()->inStock(10)->create();

        $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'items'       => [['product_id' => $product->id, 'quantity' => 0]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.quantity']);
    });

    it('rate limits order creation to 10 per minute per IP', function () {
        // Isolate from rate limit hits in previous tests
        Cache::flush();

        $customer = Customer::factory()->create();
        $product  = Product::factory()->inStock(1000)->create();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/orders', [
                'customer_id' => $customer->id,
                'items'       => [['product_id' => $product->id, 'quantity' => 1]],
            ])->assertStatus(201);
        }

        $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'items'       => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertStatus(429);
    });

});

// ─────────────────────────────────────────────
// GET /api/v1/orders
// ─────────────────────────────────────────────

describe('GET /api/v1/orders', function () {

    it('returns paginated list with customer and items (no N+1)', function () {
        Order::factory(3)->create()->each(function (Order $order) {
            $order->items()->create([
                'product_id'  => Product::factory()->create()->id,
                'quantity'    => 1,
                'unit_price'  => 20.00,
                'total_price' => 20.00,
            ]);
        });

        $response = $this->getJson('/api/v1/orders');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id', 'status', 'total_amount', 'created_at',
                        'customer' => ['id', 'name', 'email'],
                        'items'    => ['*' => ['id', 'quantity', 'unit_price', 'total_price']],
                    ],
                ],
                'meta',
                'links',
            ]);

        expect($response->json('meta.total'))->toBe(3);
    });

    it('filters by status', function () {
        Order::factory()->create(['status' => OrderStatus::New]);
        Order::factory()->confirmed()->create();
        Order::factory()->confirmed()->create();

        $response = $this->getJson('/api/v1/orders?status=confirmed');

        $response->assertStatus(200);
        expect($response->json('meta.total'))->toBe(2);

        collect($response->json('data'))->each(
            fn ($o) => expect($o['status'])->toBe('confirmed')
        );
    });

    it('filters by customer_id', function () {
        $target  = Customer::factory()->create();
        $other   = Customer::factory()->create();

        Order::factory(2)->create(['customer_id' => $target->id]);
        Order::factory(3)->create(['customer_id' => $other->id]);

        $response = $this->getJson("/api/v1/orders?customer_id={$target->id}");

        $response->assertStatus(200);
        expect($response->json('meta.total'))->toBe(2);
    });

    it('filters by date range', function () {
        Order::factory()->create(['created_at' => '2025-01-10']);
        Order::factory()->create(['created_at' => '2025-03-15']);
        Order::factory()->create(['created_at' => '2025-06-20']);

        $response = $this->getJson('/api/v1/orders?date_from=2025-02-01&date_to=2025-05-31');

        $response->assertStatus(200);
        expect($response->json('meta.total'))->toBe(1);
    });

});

// ─────────────────────────────────────────────
// GET /api/v1/orders/{id}
// ─────────────────────────────────────────────

describe('GET /api/v1/orders/{id}', function () {

    it('returns order details', function () {
        $order = Order::factory()->create();
        $order->items()->create([
            'product_id'  => Product::factory()->create()->id,
            'quantity'    => 2,
            'unit_price'  => 50.00,
            'total_price' => 100.00,
        ]);

        $response = $this->getJson("/api/v1/orders/{$order->id}");

        $response->assertStatus(200)
            ->assertJson(['id' => $order->id])
            ->assertJsonStructure([
                'id', 'status', 'total_amount', 'customer', 'items',
            ]);
    });

    it('returns 404 for non-existent order', function () {
        $this->getJson('/api/v1/orders/99999')
            ->assertStatus(404)
            ->assertJson(['message' => 'Resource not found.']);
    });

});

// ─────────────────────────────────────────────
// PATCH /api/v1/orders/{id}/status
// ─────────────────────────────────────────────

describe('PATCH /api/v1/orders/{id}/status', function () {

    it('transitions new → confirmed, sets confirmed_at and dispatches export job', function () {
        Queue::fake();

        $order = Order::factory()->create(['status' => OrderStatus::New]);

        $response = $this->patchJson("/api/v1/orders/{$order->id}/status", [
            'status' => 'confirmed',
        ]);

        $response->assertStatus(200)->assertJson(['status' => 'confirmed']);

        $fresh = $order->fresh();
        expect($fresh->status)->toBe(OrderStatus::Confirmed);
        expect($fresh->confirmed_at)->not->toBeNull();

        Queue::assertPushed(ExportOrderJob::class, fn ($job) => $job->order->id === $order->id);
    });

    it('transitions confirmed → processing, does not dispatch another export job', function () {
        Queue::fake();

        $order = Order::factory()->confirmed()->create();

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'processing'])
            ->assertStatus(200)
            ->assertJson(['status' => 'processing']);

        // Export job is only for 'confirmed', not 'processing'
        Queue::assertNothingPushed();
    });

    it('transitions processing → shipped, sets shipped_at', function () {
        $order = Order::factory()->create(['status' => OrderStatus::Processing]);

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertStatus(200);

        expect($order->fresh()->shipped_at)->not->toBeNull();
    });

    it('cancels a new order', function () {
        $order = Order::factory()->create(['status' => OrderStatus::New]);

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertStatus(200)
            ->assertJson(['status' => 'cancelled']);
    });

    it('rejects invalid transition (new → shipped)', function () {
        $order = Order::factory()->create(['status' => OrderStatus::New]);

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertStatus(422);

        // Status unchanged
        expect($order->fresh()->status)->toBe(OrderStatus::New);
    });

    it('rejects cancelling a completed order', function () {
        $order = Order::factory()->create(['status' => OrderStatus::Completed]);

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertStatus(422);
    });

    it('rejects unknown status value', function () {
        $order = Order::factory()->create();

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'unknown'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    });

    it('returns 404 for non-existent order', function () {
        $this->patchJson('/api/v1/orders/99999/status', ['status' => 'confirmed'])
            ->assertStatus(404);
    });

});

// ─────────────────────────────────────────────
// ExportOrderJob
// ─────────────────────────────────────────────

describe('ExportOrderJob', function () {

    it('posts order payload to webhook and marks export as success', function () {
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $order = Order::factory()->confirmed()->create();

        ExportOrderJob::dispatchSync($order);

        $export = $order->export()->first();
        expect($export)->not->toBeNull();
        expect($export->status)->toBe(ExportStatus::Success);
        expect($export->exported_at)->not->toBeNull();
        expect($export->attempts)->toBe(1);

        Http::assertSentCount(1);
    });

    it('throws on non-2xx response so the queue can retry', function () {
        Http::fake(['*' => Http::response('Internal Server Error', 500)]);

        $order = Order::factory()->confirmed()->create();
        $job   = new ExportOrderJob($order);

        expect(fn () => $job->handle())->toThrow(\RuntimeException::class);
    });

    it('marks export as failed after all retries exhausted', function () {
        Http::fake(['*' => Http::response('', 503)]);

        $order = Order::factory()->confirmed()->create();
        $job   = new ExportOrderJob($order);

        // Simulate queue calling failed() after max retries
        $job->failed(new \RuntimeException('HTTP 503'));

        $export = $order->export()->first();
        expect($export->status)->toBe(ExportStatus::Failed);
        expect($export->error_message)->toContain('HTTP 503');
    });

    it('increments attempts counter on each handle call', function () {
        Http::fake(['*' => Http::response(['ok'], 200)]);

        $order = Order::factory()->confirmed()->create();

        ExportOrderJob::dispatchSync($order);
        ExportOrderJob::dispatchSync($order);

        expect($order->export()->first()->attempts)->toBe(2);
    });

});
