<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('aliyuns', static function (Blueprint $table) {
            $table->comment('阿里云配置表');
            $table->id();
            $table->tenant();
            $table->string('name')
                ->comment('配置名称');
            $table->string('app_id')
                ->index();
            $table->text('app_secret');
            $table->easyStatus();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('wechats', static function (Blueprint $table) {
            $table->comment('微信应用配置表');
            $table->id();
            $table->tenant();
            $table->string('name')
                ->comment('应用名称');
            $table->string('app_id')
                ->index();
            $table->text('app_secret');
            $table->easyStatus();
            $table->boolean('is_connected')
                ->default(false)
                ->index();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('wechat_payments', static function (Blueprint $table) {
            $table->comment('微信支付配置表');
            $table->id();
            $table->tenant();
            $table->unsignedBigInteger('wechat_id')
                ->index()
                ->comment('微信应用ID');
            $table->string('name')
                ->comment('商户名称');
            $table->string('mch_id')
                ->index();
            $table->text('secret');
            $table->text('public_key')
                ->nullable();
            $table->text('private_key')
                ->nullable();
            $table->text('platform_cert')
                ->nullable()
                ->comment('微信支付平台证书（PEM，用于回调验签）');
            $table->easyStatus();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('wechat_minis', static function (Blueprint $table) {
            $table->comment('微信小程序配置表');
            $table->id();
            $table->tenant();
            $table->string('name')
                ->comment('小程序名称');
            $table->string('app_id')
                ->index();
            $table->text('app_secret');
            $table->easyStatus();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('alipays', static function (Blueprint $table) {
            $table->comment('支付宝应用配置表');
            $table->id();
            $table->tenant();
            $table->string('name')
                ->comment('应用名称');
            $table->string('app_id')
                ->index();
            $table->text('public_key')
                ->nullable();
            $table->text('private_key')
                ->nullable();
            $table->text('alipay_public_key')
                ->nullable()
                ->comment('支付宝公钥');
            $table->text('app_public_cert')
                ->nullable()
                ->comment('应用公钥证书（PEM）');
            $table->text('alipay_public_cert')
                ->nullable()
                ->comment('支付宝公钥证书（PEM）');
            $table->text('alipay_root_cert')
                ->nullable()
                ->comment('支付宝根证书（PEM）');
            $table->easyStatus();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('alipays');
        Schema::dropIfExists('wechat_minis');
        Schema::dropIfExists('wechat_payments');
        Schema::dropIfExists('wechats');
        Schema::dropIfExists('aliyuns');
    }
};
