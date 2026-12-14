<?php

namespace Tests\Unit;

use App\Services\ProductQuantity;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductQuantityTest extends TestCase
{
    #[DataProvider('productNames')]
    public function test_it_extracts_pack_quantity_from_product_name(string $name, int $expected): void
    {
        $this->assertSame($expected, ProductQuantity::fromName($name));
    }

    public static function productNames(): array
    {
        return [
            'RM product' => ['RM GELO COCO 30 un', 30],
            'FORT product' => ['FORT GELO MELANCIA 30 un', 30],
            'ALOHA product' => ['ALOHA GELO COCO 28 un', 28],
            'composite flavor' => ['ALOHA GELO PESSEGO C/ MORANGO 28 un', 28],
            'case and spacing variation' => ['Produto  36 UN', 36],
            'missing quantity' => ['Produto sem quantidade', 28],
        ];
    }
}
