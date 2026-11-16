<?php

namespace Tests\Feature\Database;

use App\Enums\Foundation\SocialiteProvider;
use App\Enums\Mall\ProductStatus;
use App\Models\Foundation\Socialite;
use App\Models\Foundation\SocialiteAccount;
use App\Models\Mall\Product;
use App\Models\System\Tenant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
            'status' => ProductStatus::Up,
            'fulfillment_type' => ['mail'],
        ]);

        $pickup = Product::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'status' => ProductStatus::Up,
            'fulfillment_type' => ['pickup'],
        ]);

        $ids = Product::query()->ofFilter('freeShip')->pluck('id')->all();

        $this->assertContains($pickup->getKey(), $ids);
        $this->assertNotContains($mail->getKey(), $ids);
    }

    public function test_socialite_provider_migration_preserves_existing_bindings(): void
    {
        $account = SocialiteAccount::create(['provider' => SocialiteProvider::WeChat, 'name' => '已有应用', 'app_key' => 'wx-existing', 'app_secret' => 'secret']);
        $binding = Socialite::create(['account_id' => $account->getKey(), 'provider_id' => 'existing-openid']);
        Schema::table('socialites', static function (Blueprint $table): void {
            $table->dropColumn('provider');
        });
        $migration = require database_path('migrations/0001_05_00_000003_add_missing_provider_to_socialites_table.php');
        $migration->up();
        $migration->up();

        $this->assertSame(SocialiteProvider::WeChat, $binding->fresh()->provider);
        $this->assertSame('existing-openid', $binding->fresh()->provider_id);
    }
}
