<?php

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Models\Order;
use App\Models\OrderExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExportOrderJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly Order $order,
    ) {}

    public function handle(): void
    {
        /** @var OrderExport $export */
        $export = OrderExport::firstOrCreate(
            ['order_id' => $this->order->id],
            ['status' => ExportStatus::Pending, 'attempts' => 0],
        );

        $export->increment('attempts');

        $webhookUrl = config('services.export.webhook_url');

        $payload = [
            'order_id'     => $this->order->id,
            'customer_id'  => $this->order->customer_id,
            'status'       => $this->order->status->value,
            'total_amount' => (float) $this->order->total_amount,
            'confirmed_at' => $this->order->confirmed_at?->toIso8601String(),
            'exported_at'  => now()->toIso8601String(),
        ];

        $response = Http::timeout(15)->post($webhookUrl, $payload);

        if ($response->successful()) {
            $export->update([
                'status'      => ExportStatus::Success,
                'exported_at' => now(),
                'error_message' => null,
            ]);

            Log::info('Order exported successfully.', ['order_id' => $this->order->id]);
        } else {
            throw new \RuntimeException(
                "Export failed for order #{$this->order->id}: HTTP {$response->status()}"
            );
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('ExportOrderJob permanently failed.', [
            'order_id' => $this->order->id,
            'error'    => $exception->getMessage(),
        ]);

        OrderExport::updateOrCreate(
            ['order_id' => $this->order->id],
            [
                'status'        => ExportStatus::Failed,
                'error_message' => $exception->getMessage(),
            ]
        );
    }
}
