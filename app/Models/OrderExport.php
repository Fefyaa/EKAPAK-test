<?php

namespace App\Models;

use App\Enums\ExportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderExport extends Model
{
    protected $fillable = [
        'order_id',
        'status',
        'attempts',
        'exported_at',
        'error_message',
    ];

    protected $casts = [
        'status'      => ExportStatus::class,
        'attempts'    => 'integer',
        'exported_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
