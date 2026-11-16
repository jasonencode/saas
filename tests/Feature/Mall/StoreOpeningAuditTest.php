<?php

namespace Tests\Feature\Mall;

use App\Enums\System\AdminType;
use App\Models\System\Administrator;
use App\Models\System\EventLog;
use App\Models\System\Tenant;
use App\Services\Mall\StoreService;
use App\Services\System\EventLogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class StoreOpeningAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_confirmation_opens_store_and_records_approval_actor(): void
    {
        $tenant = Tenant::factory()->create();
        $operator = Administrator::factory()->create();
        $configure = service(StoreService::class)->openStore($tenant, ['store_name' => '已确认店铺'], $operator);

        $this->assertTrue($configure->isOpened());
        $log = EventLog::where('event', 'store.opened')->sole();
        $this->assertSame($operator->getKey(), $log->actor_id);
        $this->assertSame($operator->getMorphClass(), $log->actor_type);
        $this->assertSame($tenant->getKey(), $log->payload['tenant_id']);
        $this->assertSame('direct_confirmation', $log->payload['approval']);
        $this->assertSame($configure->getKey(), $log->subject_id);
    }

    public function test_repeated_confirmation_does_not_duplicate_opening_event(): void
    {
        $tenant = Tenant::factory()->create();
        $operator = Administrator::factory()->create();
        $service = service(StoreService::class);
        $service->openStore($tenant, ['store_name' => '店铺'], $operator);
        $service->openStore($tenant, ['store_name' => '店铺'], $operator);

        $this->assertSame(1, EventLog::where('event', 'store.opened')->count());
    }

    public function test_opening_requires_permission_even_when_service_is_called_directly(): void
    {
        Administrator::factory()->create();
        $operator = Administrator::factory()->create(['type' => AdminType::Admin]);
        $tenant = Tenant::factory()->create();
        $this->expectException(AuthorizationException::class);
        service(StoreService::class)->openStore($tenant, ['store_name' => '店铺'], $operator);
    }

    public function test_log_failure_rolls_back_store_opening(): void
    {
        $tenant = Tenant::factory()->create();
        $operator = Administrator::factory()->create();
        $mock = Mockery::mock(EventLogService::class);
        $mock->shouldReceive('write')->once()->andReturnNull();
        $this->app->instance(EventLogService::class, $mock);
        try {
            service(StoreService::class)->openStore($tenant, ['store_name' => '店铺'], $operator);
            $this->fail('审计写入失败不得开通商城');
        } catch (RuntimeException $exception) {
            $this->assertSame('开通审批日志写入失败', $exception->getMessage());
        }
        $this->assertDatabaseMissing('store_configures', ['tenant_id' => $tenant->getKey()]);
    }
}
