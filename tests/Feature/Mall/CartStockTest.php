<?php

namespace Tests\Feature\Mall;

use App\Models\Mall\Product;
use App\Models\Mall\Sku;
use App\Models\User\User;
use App\Services\Mall\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class CartStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_add_checks_total_quantity_without_changing_stock(): void
    {
        $product = Product::factory()->create();
        $sku = Sku::factory()->create(['product_id' => $product->id, 'stock' => 5]);
        $service = service(CartService::class);
        $cart = $service->getOrCreateCart(User::factory()->create());
        $item = $service->addItem($cart, $sku, 3);

        try {
            $service->addItem($cart, $sku, 3);
            $this->fail('Expected insufficient stock');
        } catch (RuntimeException $exception) {
            $this->assertSame('商品库存不足', $exception->getMessage());
        }

        $this->assertSame(3, $item->fresh()->qty);
        $this->assertSame(5, $sku->fresh()->stock);
        $this->assertSame(5, $service->addItem($cart, $sku, 2)->qty);
    }
}
