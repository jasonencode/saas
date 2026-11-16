<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * 补齐已安装数据库的三方平台类型，新建库已有该列时只回填缺失值。
     */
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

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('socialites', static function (Blueprint $table): void {
            $table->dropColumn('provider');
        });
    }
};
