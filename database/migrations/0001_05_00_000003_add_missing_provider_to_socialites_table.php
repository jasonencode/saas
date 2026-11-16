<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('socialites', 'provider')) {
            Schema::table('socialites', static function (Blueprint $table): void {
                $table->string('provider', 64)->nullable()->index()->comment('三方平台类型');
            });
        }

        DB::table('socialites')->whereNull('provider')->update([
            'provider' => DB::raw('(SELECT provider FROM socialite_accounts WHERE socialite_accounts.id = socialites.account_id)'),
        ]);
    }

    public function down(): void
    {
        // 原始建表已包含此列，回滚补齐迁移时保留字段与绑定数据。
    }
};
