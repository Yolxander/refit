<?php

namespace Refit\Domain;

enum Severity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
    case Info = 'info';

    public function weight(): int
    {
        return match ($this) {
            self::Critical => 100,
            self::High => 50,
            self::Medium => 20,
            self::Low => 8,
            self::Info => 2,
        };
    }

    public static function fromString(string $value): self
    {
        return self::tryFrom(strtolower($value)) ?? self::Info;
    }
}
