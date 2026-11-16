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
        Schema::create('redpacks', static function (Blueprint $table) {
            $table->comment('红包活动');
            $table->id();
            $table->tenant();
            $table->string('name')
                ->comment('活动名称');
            $table->string('description')
                ->nullable()
                ->comment('活动描述');
            $table->timestamp('start_at')
                ->nullable()
                ->comment('活动开始时间');
            $table->timestamp('end_at')
                ->nullable()
                ->comment('活动结束时间');
            $table->easyStatus();
            $table->unsignedInteger('limit_per_user')
                ->nullable()
                ->comment('每人最多领取数量，为空表示不限制');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('redpack_codes', static function (Blueprint $table) {
            $table->comment('红包码');
            $table->id();
            $table->foreignId('redpack_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('code', 64)
                ->unique()
                ->comment('唯一红包码');
            $table->decimal('amount', 12, 2)
                ->unsigned()
                ->comment('该码对应的红包金额（元）');
            $table->string('status', 16)
                ->index()
                ->default('active')
                ->comment('领取状态');
            $table->json('transfer')
                ->nullable()
                ->comment('转账原商户、接收者、金额与渠道状态快照');
            $table->string('bill_no', 64)
                ->nullable()
                ->unique()
                ->comment('商户转账单号');
            $table->unsignedBigInteger('user_id')
                ->nullable()
                ->index()
                ->comment('所属用户');
            $table->timestamp('claimed_at')
                ->nullable();
            $table->ipAddress('claimed_ip')
                ->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('redpack_codes');
        Schema::dropIfExists('redpacks');
    }
};
