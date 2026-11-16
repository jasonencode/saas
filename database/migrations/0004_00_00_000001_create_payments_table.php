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
        Schema::create('payment_orders', static function (Blueprint $table) {
            $table->comment('支付订单表');
            $table->id();
            $table->tenant();
            $table->string('no', 32)
                ->unique()
                ->comment('支付单号');
            $table->user();
            $table->nullableMorphs('paymentable');
            $table->unsignedBigInteger('wechat_payment_id')
                ->nullable()
                ->index()
                ->comment('下单使用的微信商户配置ID');
            $table->unsignedBigInteger('alipay_id')
                ->nullable()
                ->index()
                ->comment('下单使用的支付宝配置ID');
            $table->string('gateway', 32)
                ->index()
                ->comment('支付网关');
            $table->string('status', 32)
                ->index()
                ->comment('支付状态');
            $table->string('transaction_id', 64)
                ->nullable()
                ->index()
                ->comment('支付渠道流水号');
            $table->decimal('amount', 12)
                ->unsigned()
                ->comment('支付金额');
            $table->decimal('paid_amount', 12)
                ->unsigned()
                ->nullable()
                ->comment('渠道实收金额');
            $table->timestamp('paid_at')
                ->nullable()
                ->comment('支付时间');
            $table->timestamp('expired_at')
                ->nullable()
                ->comment('过期时间');
            $table->ipAddress('ip')
                ->nullable()
                ->comment('支付IP');
            $table->text('user_agent')
                ->nullable()
                ->comment('支付设备');
            $table->timestamps();
            $table->softDeletes()
                ->index();
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['user_id', 'status', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('payment_refunds', static function (Blueprint $table) {
            $table->comment('支付退款表');
            $table->id();
            $table->tenant();
            $table->string('no', 32)
                ->unique()
                ->comment('退款单号');
            $table->unsignedBigInteger('payment_order_id')
                ->index()
                ->comment('支付订单ID');
            $table->decimal('amount', 12)
                ->unsigned()
                ->comment('退款金额');
            $table->string('reason')
                ->nullable()
                ->comment('退款原因');
            $table->string('status', 32)
                ->index()
                ->comment('退款状态');
            $table->string('failed_reason')
                ->nullable()
                ->comment('退款失败原因');
            $table->string('channel_refund_no', 64)
                ->nullable()
                ->comment('支付通道退款单号（如微信 refund_id）');
            $table->nullableMorphs('source'); // 退款来源单据，如商城售后单
            $table->timestamp('refunded_at')
                ->nullable()
                ->comment('退款完成时间');
            $table->ipAddress('ip')
                ->nullable()
                ->comment('发起退款时的IP');
            $table->text('user_agent')
                ->nullable()
                ->comment('发起退款时的设备信息');
            $table->nullableMorphs('created_by'); // 创建人，可能是用户或后台管理员（系统自动发起时为空）
            $table->unsignedBigInteger('approved_by')
                ->nullable()
                ->comment('审核人，只允许是后台用户');
            $table->timestamp('approved_at')
                ->nullable()
                ->comment('审核时间');
            $table->string('rejected_reason')
                ->nullable()
                ->comment('拒绝原因');
            $table->timestamps();
            $table->softDeletes()
                ->index();
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['payment_order_id', 'status']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payment_orders');
    }
};
