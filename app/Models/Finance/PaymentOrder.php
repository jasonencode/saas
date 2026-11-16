<?php

namespace App\Models\Finance;

use App\Enums\Finance\PaymentGateway;
use App\Enums\Finance\PaymentStatus;
use App\Models\Foundation\WechatPayment;
use App\Models\Model;
use App\Models\Traits\AutoCreateOrderNo;
use App\Models\Traits\BelongsToTenant;
use App\Models\Traits\BelongsToUser;
use App\Policies\Finance\PaymentOrderPolicy;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Unguarded]
#[UsePolicy(PaymentOrderPolicy::class)]
class PaymentOrder extends Model
{
    use AutoCreateOrderNo,
        BelongsToTenant,
        BelongsToUser,
        SoftDeletes;

    /**
     * 单号前缀
     */
    protected string $orderNoPrefix = 'PA';

    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'wechat_payment_id' => 'integer',
            'alipay_id' => 'integer',
            'paid_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        self::creating(static function (self $model) {
            $model->status = PaymentStatus::Pending;
        });
    }

    /**
     * 支付关联模型
     *
     * @return MorphTo<Model>
     */
    public function paymentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * 关联微信商户配置
     *
     * @return BelongsTo<WechatPayment>
     */
    public function wechatPayment(): BelongsTo
    {
        return $this->belongsTo(WechatPayment::class, 'wechat_payment_id');
    }

    /**
     * 退款订单
     *
     * 软删的退款单同样计入可退额度，避免删除后额度复原。
     *
     * @return HasMany<PaymentRefund>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class)->withTrashed();
    }

    /**
     * 设置支付关联模型
     *
     * @param  Model  $value  支付关联模型
     */
    protected function setPaymentableAttribute(Model $value): void
    {
        $this->attributes['paymentable_type'] = $value->getMorphClass();
        $this->attributes['paymentable_id'] = $value->getKey();
    }
}
