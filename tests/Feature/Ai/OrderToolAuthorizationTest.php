<?php

namespace Tests\Feature\Ai;

use App\Ai\Agents\BusinessAnalyticsAgent;
use App\Ai\Agents\OrderFollowUpAgent;
use App\Ai\Tools\GetOrderDetail;
use App\Enums\System\AdminType;
use App\Models\Mall\Order;
use App\Models\System\Administrator;
use App\Models\System\AdminRole;
use App\Models\System\AdminRolePermission;
use App\Models\System\Tenant;
use App\Policies\Mall\OrderPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

class OrderToolAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_agent_tools_refuse_an_administrator_without_order_permissions(): void
    {
        Administrator::factory()->create();
        $admin = Administrator::factory()->create();
        $tenant = Tenant::factory()->create();
        $order = Order::factory()->paid()->create(['tenant_id' => $tenant->id]);
        $this->assertFalse(Gate::forUser($admin)->allows('view', $order));
        $tools = [...(new OrderFollowUpAgent($tenant->id, $admin))->tools(), ...(new BusinessAnalyticsAgent($tenant->id, $admin))->tools()];

        foreach ($tools as $tool) {
            try {
                $tool->handle(new Request(['no' => $order->no]));
                $this->fail($tool::class.' 未拒绝无权限管理员');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_detail_requires_view_permission_in_addition_to_list_permission(): void
    {
        Administrator::factory()->create();
        $admin = Administrator::factory()->create();
        $role = AdminRole::create(['name' => '仅列表', 'is_sys' => false]);
        $admin->roles()->attach($role);
        AdminRolePermission::create(['role_id' => $role->id, 'policy' => OrderPolicy::class, 'method' => 'viewAny']);
        $order = Order::factory()->paid()->create();
        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', Order::class));
        $this->assertFalse(Gate::forUser($admin)->allows('view', $order));

        $this->expectException(AuthorizationException::class);
        (new GetOrderDetail(null, $admin))->handle(new Request(['no' => $order->no]));
    }

    public function test_tenant_administrator_cannot_select_platform_or_another_tenant(): void
    {
        Administrator::factory()->create();
        $admin = Administrator::factory()->create(['type' => AdminType::Tenant]);
        $own = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $admin->tenants()->attach($own);
        $role = AdminRole::create(['tenant_id' => $own->id, 'name' => '订单列表', 'is_sys' => true]);
        $admin->roles()->attach($role);
        AdminRolePermission::create(['role_id' => $role->id, 'policy' => OrderPolicy::class, 'method' => 'viewAny']);

        foreach ([null, $other->id] as $tenantId) {
            try {
                (new OrderFollowUpAgent($tenantId, $admin))->tools()[0]->handle(new Request);
                $this->fail('租户管理员不应扩大查询范围');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_authorized_tenant_administrator_can_read_own_order(): void
    {
        Administrator::factory()->create();
        $admin = Administrator::factory()->create(['type' => AdminType::Tenant]);
        $tenant = Tenant::factory()->create();
        $admin->tenants()->attach($tenant);
        $role = AdminRole::create(['tenant_id' => $tenant->id, 'name' => '跟单', 'is_sys' => false]);
        $admin->roles()->attach($role);
        foreach (['viewAny', 'view'] as $method) {
            AdminRolePermission::create(['role_id' => $role->id, 'policy' => OrderPolicy::class, 'method' => $method]);
        }
        $order = Order::factory()->paid()->create(['tenant_id' => $tenant->id]);

        $result = json_decode((string) (new GetOrderDetail($tenant->id, $admin))->handle(new Request(['no' => $order->no])), true);
        $this->assertSame($order->no, $result['order_no']);
    }
}
