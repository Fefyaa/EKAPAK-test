<?php

namespace App\Enums;

enum OrderStatus: string
{
    case New       = 'new';
    case Confirmed = 'confirmed';
    case Processing = 'processing';
    case Shipped   = 'shipped';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::New        => [self::Confirmed, self::Cancelled],
            self::Confirmed  => [self::Processing, self::Cancelled],
            self::Processing => [self::Shipped],
            self::Shipped    => [self::Completed],
            self::Completed  => [],
            self::Cancelled  => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::New        => 'New',
            self::Confirmed  => 'Confirmed',
            self::Processing => 'Processing',
            self::Shipped    => 'Shipped',
            self::Completed  => 'Completed',
            self::Cancelled  => 'Cancelled',
        };
    }
}
