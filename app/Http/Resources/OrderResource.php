<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'status'       => $this->status->value,
            'total_amount' => (float) $this->total_amount,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'shipped_at'   => $this->shipped_at?->toIso8601String(),
            'created_at'   => $this->created_at->toIso8601String(),
            'customer'     => new CustomerResource($this->whenLoaded('customer')),
            'items'        => OrderItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
