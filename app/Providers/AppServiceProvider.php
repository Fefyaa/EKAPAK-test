<?php

namespace App\Providers;

use App\Events\OrderStatusChanged;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Listeners\DispatchOrderExportOnConfirmed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        JsonResource::withoutWrapping();

        $this->registerRateLimiters();
        $this->registerEventListeners();
        $this->registerExceptionHandlers();
    }

    private function registerRateLimiters(): void
    {
        RateLimiter::for('create-order', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });
    }

    private function registerEventListeners(): void
    {
        Event::listen(OrderStatusChanged::class, DispatchOrderExportOnConfirmed::class);
    }

    private function registerExceptionHandlers(): void
    {
        $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class)
            ->renderable(function (InsufficientStockException $e, Request $request) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json(['message' => $e->getMessage()], 422);
                }
            });

        $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class)
            ->renderable(function (InvalidStatusTransitionException $e, Request $request) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json(['message' => $e->getMessage()], 422);
                }
            });
    }
}
