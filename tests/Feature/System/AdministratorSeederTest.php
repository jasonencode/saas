<?php

namespace Tests\Feature\System;

use App\Enums\System\AdminType;
use App\Models\System\Administrator;
use Database\Seeders\AdministratorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * 初始平台管理员播种
 */
class AdministratorSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_does_nothing_without_credentials(): void
    {
        config([
            'custom.bootstrap_admin.username' => null,
            'custom.bootstrap_admin.password' => null,
        ]);

        (new AdministratorSeeder)->run();

        $this->assertSame(0, Administrator::query()->count());
    }

    public function test_it_creates_the_platform_administrator_from_config(): void
    {
        config([
            'custom.bootstrap_admin.username' => 'platform-admin',
            'custom.bootstrap_admin.password' => 'strong-password',
        ]);

        (new AdministratorSeeder)->run();

        $admin = Administrator::where('username', 'platform-admin')->sole();

        $this->assertSame(AdminType::Admin, $admin->type);
        $this->assertTrue(Hash::check('strong-password', $admin->password));
        $this->assertTrue($admin->isAdministrator());
    }

    public function test_it_is_idempotent_and_restores_a_soft_deleted_bootstrap_admin(): void
    {
        config([
            'custom.bootstrap_admin.username' => 'platform-admin',
            'custom.bootstrap_admin.password' => 'strong-password',
        ]);

        (new AdministratorSeeder)->run();

        $admin = Administrator::where('username', 'platform-admin')->sole();

        // 超管模型禁止删除，这里直接模拟历史软删数据
        DB::table('administrators')->where('id', $admin->getKey())->update(['deleted_at' => now()]);

        (new AdministratorSeeder)->run();

        $this->assertSame(1, Administrator::withTrashed()->where('username', 'platform-admin')->count());
        $this->assertFalse(Administrator::where('username', 'platform-admin')->sole()->trashed());
    }
}
