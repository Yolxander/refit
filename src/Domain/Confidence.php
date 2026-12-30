<?php

namespace Refit\Domain;

enum Confidence: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function factor(): float
    {
        return match ($this) {
            self::High => 1.0,
            self::Medium => 0.7,
            self::Low => 0.4,
        };
    }
}
