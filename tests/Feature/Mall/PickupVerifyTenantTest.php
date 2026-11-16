<?php

namespace Tests\Feature\Mall;

use App\Enums\Mall\FulfillmentType;
use App\Enums\Mall\OrderStatus;
use App\Events\Mall\OrderVerified;
use App\Models\Mall\Order;
use App\Models\System\Administrator;
use App\Models\System\Tenant;
use App\Models\User\User;
use App\Services\Mall\OrderService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

/**
 * 自提核销在命令/队列复用时按操作者归属校验租户
 */
class PickupVerifyTenantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 模拟无面板上下文（命令行/队列）
        Filament::setTenant(null);
    }

    public function test_operator_from_another_tenant_cannot_verify_the_order(): void
    {
        Event::fake([OrderVerified::class]);

        $tenant = Tenant::factory()->create();
        $order = $this->makeOrder($tenant);

        $otherTenant = Tenant::factory()->create();
        $operator = Administrator::factory()->tenantAdmin()->create();
        $operator->tenants()->attach($otherTenant);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('订单不属于当前租户');

        service(OrderService::class)->verify($order, $operator, 'PICK-001');
    }

    public function test_operator_from_the_same_tenant_can_verify_the_order(): void
    {
        Event::fake([OrderVerified::class]);

        $tenant = Tenant::factory()->create();
        $order = $this->makeOrder($tenant);

        $operator = Administrator::factory()->tenantAdmin()->create();
        $operator->tenants()->attach($tenant);

        service(OrderService::class)->verify($order, $operator, 'PICK-001');

        $order->refresh();

        $this->assertSame(OrderStatus::Verified, $order->status);
        $this->assertSame($operator->getKey(), (int) $order->verified_by);
    }

    private function makeOrder(Tenant $tenant): Order
    {
        return Order::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'user_id' => User::factory()->create()->getKey(),
            'status' => OrderStatus::PickupPending,
            'fulfillment_type' => FulfillmentType::Pickup,
            'pickup_code' => 'PICK-001',
            'expired_at' => now()->addHour(),
        ]);
    }
}
