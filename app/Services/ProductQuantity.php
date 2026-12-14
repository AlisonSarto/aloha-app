<?php

namespace App\Services;

class ProductQuantity
{
    public static function fromName(string $name): int
    {
        return preg_match('/\b(\d+)\s*un\b/i', $name, $matches)
            ? (int) $matches[1]
            : 28;
    }
}
