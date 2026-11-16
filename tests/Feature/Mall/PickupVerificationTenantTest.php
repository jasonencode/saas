<?php

namespace Tests\Feature\Mall;

use App\Enums\Mall\FulfillmentType;
use App\Enums\Mall\OrderStatus;
use App\Models\Mall\Order;
use App\Models\System\Administrator;
use App\Models\System\Tenant;
use App\Policies\Mall\OrderPolicy;
use App\Services\Mall\OrderService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\GrantsPermissions;
use Tests\TestCase;

class PickupVerificationTenantTest extends TestCase
{
    use GrantsPermissions;
    use RefreshDatabase;

    public function test_tenant_operator_cannot_verify_another_tenant_order_without_panel_context(): void
    {
        $tenant = Tenant::factory()->create();
        $operator = Administrator::factory()->tenantAdmin()->create(['id' => 2]);
        $operator->tenants()->attach($tenant);
        $this->grantPolicyPermissions($operator, [OrderPolicy::class]);
        $order = $this->pickupOrder(Tenant::factory()->create());
        Filament::setTenant(null, isQuiet: true);

        try {
            service(OrderService::class)->verify($order, $operator, $order->pickup_code);
            $this->fail('无面板上下文也应拒绝跨租户核销');
        } catch (RuntimeException $exception) {
            $this->assertSame('订单不属于当前租户', $exception->getMessage());
        }

        $this->assertSame(OrderStatus::PickupPending, $order->fresh()->status);
        $this->assertNull($order->fresh()->verified_at);
    }

    public function test_tenant_operator_can_verify_own_order_without_panel_context(): void
    {
        $tenant = Tenant::factory()->create();
        $operator = Administrator::factory()->tenantAdmin()->create(['id' => 2]);
        $operator->tenants()->attach($tenant);
        $this->grantPolicyPermissions($operator, [OrderPolicy::class]);
        $order = $this->pickupOrder($tenant);
        Filament::setTenant(null, isQuiet: true);

        service(OrderService::class)->verify($order, $operator, $order->pickup_code);

        $this->assertSame(OrderStatus::Verified, $order->fresh()->status);
        $this->assertSame($operator->getKey(), $order->fresh()->verified_by);
    }

    private function pickupOrder(Tenant $tenant): Order
    {
        return Order::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'fulfillment_type' => FulfillmentType::Pickup,
            'status' => OrderStatus::PickupPending,
            'pickup_code' => 'PICKUP123',
        ]);
    }
}
