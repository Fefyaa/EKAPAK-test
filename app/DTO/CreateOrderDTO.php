<?php

namespace App\DTO;

final readonly class CreateOrderDTO
{
    /**
     * @param int   $customerId
     * @param array $items  [['product_id' => int, 'quantity' => int], ...]
     */
    public function __construct(
        public int   $customerId,
        public array $items,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            customerId: (int) $data['customer_id'],
            items: $data['items'],
        );
    }
}
