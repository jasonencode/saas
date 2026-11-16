<?php

namespace Database\Seeders;

use App\Enums\System\AdminType;
use App\Models\System\Administrator;
use Illuminate\Database\Seeder;

/**
 * 初始平台管理员
 *
 * 仅在显式配置 ADMIN_USERNAME / ADMIN_PASSWORD 时创建，避免默认弱口令。
 */
class AdministratorSeeder extends Seeder
{
    public function run(): void
    {
        $username = (string) config('custom.bootstrap_admin.username');
        $password = (string) config('custom.bootstrap_admin.password');

        if ($username === '' || $password === '') {
            return;
        }

        $administrator = Administrator::withTrashed()->firstOrNew(['username' => $username]);

        if ($administrator->exists && !$administrator->trashed()) {
            return;
        }

        $administrator->fill([
            'type' => AdminType::Admin,
            'name' => '平台管理员',
            'password' => $password,
        ]);
        $administrator->deleted_at = null;
        $administrator->save();
    }
}
