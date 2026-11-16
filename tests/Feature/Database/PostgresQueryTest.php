<?php

namespace Tests\Feature\Database;

use App\Models\Mall\Product;
use App\Models\System\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * PostgreSQL 专用 SQL 回归
 *
 * 默认测试库为 SQLite，本组用例需要 PostgreSQL：
 * `DB_CONNECTION=pgsql ... php artisan test --group=pgsql`
 */
#[Group('pgsql')]
class PostgresQueryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('需要 PostgreSQL 连接');
        }
    }

    public function test_free_ship_filter_matches_the_jsonb_operator_semantics(): void
    {
        $tenant = Tenant::factory()->create();

        $mail = Product::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'status' => true,
            'fulfillment_type' => ['mail'],
        ]);

        $pickup = Product::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'status' => true,
            'fulfillment_type' => ['pickup'],
        ]);

        $ids = Product::query()->ofFilter('freeShip')->pluck('id')->all();

        $this->assertContains($pickup->getKey(), $ids);
        $this->assertNotContains($mail->getKey(), $ids);
    }
}
