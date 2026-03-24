<?php

namespace App\Listeners;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Jobs\ExportOrderJob;

class DispatchOrderExportOnConfirmed
{
    public function handle(OrderStatusChanged $event): void
    {
        if ($event->newStatus === OrderStatus::Confirmed) {
            ExportOrderJob::dispatch($event->order);
        }
    }
}
