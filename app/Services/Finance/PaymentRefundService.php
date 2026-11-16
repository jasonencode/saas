<?php

namespace App\Services\Finance;

use App\Contracts\ServiceInterface;
use App\Enums\Finance\AccountAssetType;
use App\Enums\Finance\PaymentGateway;
use App\Enums\Finance\PaymentRefundStatus;
use App\Enums\Finance\PaymentStatus;
use App\Enums\User\UserAccountLogType;
use App\Events\Finance\PaymentRefundCompleted;
use App\Models\Finance\PaymentOrder;
use App\Models\Finance\PaymentRefund;
use App\Models\Finance\UserAccount;
use App\Models\Finance\UserAccountLog;
use App\Models\Mall\Refund;
use App\Services\Foundation\AlipayService;
use App\Services\Foundation\WechatPaymentService;
use App\Services\Mall\RefundService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * 支付退款单服务
 *
 * 支付侧退款闭环：申请（Pending）→ 财务审核（Approved / Rejected）→ 原路退回
 * （Processing → Completed / Failed）→ 失败可重试。退款一律走原支付通道：
 * 微信退回微信，余额退回用户余额。
 */
class PaymentRefundService implements ServiceInterface
{
    /**
     * 计入已退款金额的状态（申请中与已完成都占用可退额度）
     */
    public const array OCCUPIED_STATUSES = [
        PaymentRefundStatus::Pending,
        PaymentRefundStatus::Approved,
        PaymentRefundStatus::Processing,
        PaymentRefundStatus::Completed,
    ];

    /**
     * 计算支付单剩余可退金额
     *
     * @param  PaymentOrder  $payment  支付单
     *
     * @return string 可退金额（保留两位小数）
     */
    public function refundableAmount(PaymentOrder $payment): string
    {
        $refunded = $payment->refunds()
            ->withTrashed()
            ->whereIn('status', self::OCCUPIED_STATUSES)
            ->sum('amount');

        // 实收金额优先：旧 prepay 可能按改价前的金额收款
        $paid = (string) ($payment->paid_amount ?? $payment->amount);
        $remaining = bcsub($paid, (string) $refunded, 2);

        return bccomp($remaining, '0', 2) === -1 ? '0.00' : $remaining;
    }

    /**
     * 创建退款申请
     *
     * 仅已支付的支付单可申请；金额必须在剩余可退额度内（含审核中与处理中的占用）。
     *
     * @param  PaymentOrder  $payment  支付单
     * @param  string  $amount  退款金额（保留两位小数的字符串）
     * @param  string|null  $reason  退款原因
     * @param  Model|null  $creator  申请人（用户或后台管理员）
     * @param  Model|null  $source  来源单据（如商城售后单）
     *
     * @throws InvalidArgumentException 支付单未支付或金额超出可退额度
     * @throws Throwable
     *
     * @return PaymentRefund 创建的退款单
     */
    public function create(
        PaymentOrder $payment,
        string $amount,
        ?string $reason = null,
        ?Model $creator = null,
        ?Model $source = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): PaymentRefund {
        return DB::transaction(function () use ($payment, $amount, $reason, $creator, $source, $ip, $userAgent) {
            // 行锁串行化可退额度校验，防并发申请导致超退
            $payment = PaymentOrder::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($payment->status !== PaymentStatus::Paid) {
                throw new InvalidArgumentException('该订单未支付，无法申请退款');
            }

            if (bccomp((string) $amount, '0.01', 2) < 0) {
                throw new InvalidArgumentException('退款金额不能小于 0.01');
            }

            if (bccomp((string) $amount, $this->refundableAmount($payment), 2) === 1) {
                throw new InvalidArgumentException('该订单可退款金额不足');
            }

            $attributes = [
                'tenant_id' => $payment->tenant_id,
                'payment_order_id' => $payment->getKey(),
                'amount' => $amount,
                'reason' => $reason,
                'status' => PaymentRefundStatus::Pending,
                'ip' => $ip,
                'user_agent' => $userAgent,
            ];

            if ($creator) {
                $attributes['creator'] = $creator;
            }

            if ($source) {
                $attributes['source'] = $source;
            }

            return PaymentRefund::create($attributes);
        });
    }

    /**
     * 审核通过
     *
     * @param  PaymentRefund  $refund  退款单
     * @param  int  $approverId  审核人（后台用户）ID
     *
     * @throws InvalidArgumentException 非待审核状态
     * @throws Throwable
     */
    public function approve(PaymentRefund $refund, int $approverId): void
    {
        $affected = PaymentRefund::whereKey($refund->getKey())
            ->where('status', PaymentRefundStatus::Pending)
            ->update([
                'status' => PaymentRefundStatus::Approved,
                'approved_by' => $approverId,
                'approved_at' => now(),
            ]);

        if ($affected === 0) {
            throw new InvalidArgumentException('只能审核待处理的退款单');
        }

        $refund->refresh();
    }

    /**
     * 自动审核通过（极速退款等无人工审核场景）
     *
     * 与 approve() 的区别：不记录审核人，approved_by 保持为空，
     * 通过 approved_at 与业务日志区分自动审核。
     *
     * @param  PaymentRefund  $refund  退款单
     *
     * @throws InvalidArgumentException 非待审核状态
     */
    public function autoApprove(PaymentRefund $refund): void
    {
        $affected = PaymentRefund::whereKey($refund->getKey())
            ->where('status', PaymentRefundStatus::Pending)
            ->update([
                'status' => PaymentRefundStatus::Approved,
                'approved_by' => null,
                'approved_at' => now(),
            ]);

        if ($affected === 0) {
            throw new InvalidArgumentException('只能审核待处理的退款单');
        }

        $refund->refresh();
    }

    /**
     * 审核驳回
     *
     * @param  PaymentRefund  $refund  退款单
     * @param  int  $approverId  审核人（后台用户）ID
     * @param  string  $reason  驳回原因
     *
     * @throws InvalidArgumentException 非待审核状态
     * @throws Throwable
     */
    public function reject(PaymentRefund $refund, int $approverId, string $reason): void
    {
        DB::transaction(function () use ($refund, $approverId, $reason): void {
            $affected = PaymentRefund::whereKey($refund->getKey())
                ->where('status', PaymentRefundStatus::Pending)
                ->update([
                    'status' => PaymentRefundStatus::Rejected,
                    'approved_by' => $approverId,
                    'approved_at' => now(),
                    'rejected_reason' => $reason,
                ]);

            if ($affected === 0) {
                throw new InvalidArgumentException('只能审核待处理的退款单');
            }

            $refund->refresh();

            // 资金侧驳回意味着售后单无法继续退款，同步终结来源售后单
            $this->notifySourceFailed($refund, $reason);
        });
    }

    /**
     * 取消退款申请（用户自助）
     *
     * @param  PaymentRefund  $refund  退款单
     *
     * @throws InvalidArgumentException 非待审核状态
     * @throws Throwable
     */
    public function cancel(PaymentRefund $refund): void
    {
        DB::transaction(function () use ($refund): void {
            $affected = PaymentRefund::whereKey($refund->getKey())
                ->where('status', PaymentRefundStatus::Pending)
                ->update(['status' => PaymentRefundStatus::Cancelled]);

            if ($affected === 0) {
                throw new InvalidArgumentException('只能取消待审核的退款单');
            }

            $refund->refresh();

            $this->notifySourceFailed($refund, '支付退款已取消');
        });
    }

    /**
     * 执行退款（原路退回）
     *
     * 以「Approved → Processing」的条件更新抢占执行权，避免并发重复发起退款；
     * 通道调用在事务之外，失败时先落 Failed（含失败原因）再抛出，便于动作层提示与重试。
     *
     * @param  PaymentRefund  $refund  退款单
     *
     * @throws InvalidArgumentException 非审核通过状态
     * @throws Throwable 通道退款失败
     */
    public function execute(PaymentRefund $refund): void
    {
        $affected = PaymentRefund::whereKey($refund->getKey())
            ->where('status', PaymentRefundStatus::Approved)
            ->update([
                'status' => PaymentRefundStatus::Processing,
                'failed_reason' => null,
            ]);

        if ($affected === 0) {
            throw new InvalidArgumentException('只能执行审核通过的退款单');
        }

        $refund->refresh();

        $payment = $refund->paymentOrder;

        if (!$payment) {
            $this->markFailed($refund, '退款单未关联支付单');

            throw new RuntimeException('退款单未关联支付单');
        }

        try {
            $result = $this->refundByGateway($payment, $refund);
        } catch (Throwable $e) {
            $this->markFailed($refund, $e->getMessage());

            throw $e;
        }

        if ($result['completed']) {
            // 条件更新：若退款已被并发标记失败/人工完成，不覆盖既有终态
            $affected = PaymentRefund::whereKey($refund->getKey())
                ->where('status', PaymentRefundStatus::Processing)
                ->update([
                    'status' => PaymentRefundStatus::Completed,
                    'channel_refund_no' => $result['channel_no'],
                    'refunded_at' => now(),
                ]);

            $refund->refresh();

            // 资金已到账：通知来源单据（如商城售后单）完成退款
            if ($affected > 0) {
                $this->markPaymentRefundedIfFullyRefunded($refund);
                PaymentRefundCompleted::dispatch($refund);
            }

            return;
        }

        // 通道仍在处理中：仅在仍持有执行权时回写通道单号，避免覆盖并发人工完成
        PaymentRefund::whereKey($refund->getKey())
            ->where('status', PaymentRefundStatus::Processing)
            ->update([
                'channel_refund_no' => $result['channel_no'],
                'refunded_at' => null,
            ]);

        $refund->refresh();
    }

    /**
     * 确认通道退款已到账（微信异步处理中，人工核对后用）
     *
     * Processing 或 Failed 状态可确认完成（Failed 用于渠道已成功但本地超时记失败的补偿）；
     * 完成后同步来源售后单。
     *
     * @param  PaymentRefund  $refund  退款单
     *
     * @throws InvalidArgumentException 非退款处理中状态
     */
    public function complete(PaymentRefund $refund): void
    {
        // Failed 也允许补完成：渠道已受理但本地超时记失败的场景，回调/对账确认成功后需要自愈
        $affected = PaymentRefund::whereKey($refund->getKey())
            ->whereIn('status', [PaymentRefundStatus::Processing, PaymentRefundStatus::Failed])
            ->update([
                'status' => PaymentRefundStatus::Completed,
                'failed_reason' => null,
                'refunded_at' => now(),
            ]);

        if ($affected === 0) {
            throw new InvalidArgumentException('只能完成退款处理中或失败的退款单');
        }

        $refund->refresh();

        $this->markPaymentRefundedIfFullyRefunded($refund);

        // 资金已到账：通知来源单据（如商城售后单）完成退款
        PaymentRefundCompleted::dispatch($refund);
    }

    /**
     * 重试退款
     *
     * 仅失败状态可重试，重试即重新执行原路退回。
     *
     * @param  PaymentRefund  $refund  退款单
     *
     * @throws InvalidArgumentException 非失败状态
     * @throws Throwable
     */
    public function retry(PaymentRefund $refund): void
    {
        $affected = PaymentRefund::whereKey($refund->getKey())
            ->where('status', PaymentRefundStatus::Failed)
            ->update([
                'status' => PaymentRefundStatus::Approved,
                'failed_reason' => null,
            ]);

        if ($affected === 0) {
            throw new InvalidArgumentException('只能重试退款失败的退款单');
        }

        $refund->refresh();

        $this->execute($refund);
    }

    /**
     * 通道退款关闭/异常：退款单转失败并同步来源售后单
     *
     * @param  PaymentRefund  $refund  退款单
     * @param  string  $reason  失败原因
     */
    public function failFromGateway(PaymentRefund $refund, string $reason): void
    {
        $affected = PaymentRefund::whereKey($refund->getKey())
            ->where('status', PaymentRefundStatus::Processing)
            ->update([
                'status' => PaymentRefundStatus::Failed,
                'failed_reason' => $reason,
            ]);

        $refund->refresh();

        if ($affected === 0) {
            return;
        }

        $this->notifySourceFailed($refund, $reason);
    }

    /**
     * 标记退款失败
     *
     * @param  PaymentRefund  $refund  退款单
     * @param  string  $reason  失败原因
     */
    private function markFailed(PaymentRefund $refund, string $reason): void
    {
        // 条件更新抢占失败落库权：若退款已被人工确认到账，不得被迟到的失败结果覆盖
        $affected = PaymentRefund::whereKey($refund->getKey())
            ->where('status', PaymentRefundStatus::Processing)
            ->update([
                'status' => PaymentRefundStatus::Failed,
                'failed_reason' => $reason,
            ]);

        $refund->refresh();

        if ($affected === 0) {
            return;
        }

        // 通道失败可重试：售后单保持处理中，仅记录失败原因，待重试成功后完成
        $this->notifySourcePaymentFailed($refund, $reason);
    }

    /**
     * 支付退款被驳回/取消：来源售后单同步失败
     */
    private function notifySourceFailed(PaymentRefund $refund, string $reason): void
    {
        $source = $refund->source;

        if ($source instanceof Refund) {
            service(RefundService::class)->failFromPaymentRefund($source, $reason);
        }
    }

    /**
     * 支付退款通道失败（可重试）：来源售后单仅记录日志，不终结
     */
    private function notifySourcePaymentFailed(PaymentRefund $refund, string $reason): void
    {
        $source = $refund->source;

        if ($source instanceof Refund) {
            service(RefundService::class)->logPaymentFailure($source, $reason);
        }
    }

    /**
     * 按原支付通道退回款项
     *
     * @param  PaymentOrder  $payment  支付单
     * @param  PaymentRefund  $refund  退款单
     *
     * @throws RuntimeException 通道不支持或配置缺失
     *
     * @return array{channel_no: string|null, completed: bool} 通道退款单号与是否已到账
     */
    private function refundByGateway(PaymentOrder $payment, PaymentRefund $refund): array
    {
        return match ($payment->gateway) {
            PaymentGateway::Wechat => $this->refundToWechat($payment, $refund),
            PaymentGateway::Alipay => $this->refundToAlipay($payment, $refund),
            PaymentGateway::Balance => [
                'channel_no' => null,
                'completed' => $this->refundToBalance($payment, $refund),
            ],
            default => throw new RuntimeException(
                sprintf('支付方式「%s」暂不支持自动原路退回，请人工处理', $payment->gateway->getLabel())
            ),
        };
    }

    /**
     * 微信退款（原路退回）
     *
     * @param  PaymentOrder  $payment  支付单
     * @param  PaymentRefund  $refund  退款单
     *
     * @throws RuntimeException 未配置微信支付或通道未受理
     *
     * @return array{channel_no: string|null, completed: bool} 微信退款单号与是否已退款成功
     */
    private function refundToWechat(PaymentOrder $payment, PaymentRefund $refund): array
    {
        // 优先使用支付单锁定的商户配置；原路退回不依赖启用开关
        $config = WechatPaymentResolver::forPayment($payment, requireEnabled: false);
        $totalAmount = (string) ($payment->paid_amount ?? $payment->amount);

        $result = service(WechatPaymentService::class)->refund(
            payment: $config,
            outTradeNo: $payment->no,
            outRefundNo: $refund->no,
            refundAmount: (int) bcmul((string) $refund->amount, '100', 0),
            totalAmount: (int) bcmul($totalAmount, '100', 0),
            reason: $refund->reason,
            notifyUrl: route('payments.refunds.notify', ['refund' => $refund->getKey()]),
            requireEnabled: false,
        );

        $status = $result['status'] ?? null;

        if (!in_array($status, ['SUCCESS', 'PROCESSING'], true)) {
            throw new RuntimeException('微信退款未受理：'.json_encode($result, JSON_UNESCAPED_UNICODE));
        }

        return [
            'channel_no' => $result['refund_id'] ?? null,
            // PROCESSING 表示微信侧异步处理中，保持 Processing 状态等待人工核对
            'completed' => $status === 'SUCCESS',
        ];
    }

    /**
     * 支付宝退款（原路退回）
     *
     * @param  PaymentOrder  $payment  支付单
     * @param  PaymentRefund  $refund  退款单
     *
     * @throws RuntimeException 配置缺失或通道未受理
     *
     * @return array{channel_no: string|null, completed: bool} 支付宝交易号与是否已退款成功
     */
    private function refundToAlipay(PaymentOrder $payment, PaymentRefund $refund): array
    {
        $config = AlipayResolver::forPayment($payment, requireEnabled: false);

        return service(AlipayService::class)->refund(
            payment: $config,
            outTradeNo: $payment->no,
            outRequestNo: $refund->no,
            amount: (string) $refund->amount,
            reason: $refund->reason,
        );
    }

    /**
     * 余额退款（退回用户余额）
     *
     * @param  PaymentOrder  $payment  支付单
     * @param  PaymentRefund  $refund  退款单
     *
     * @throws RuntimeException 用户账户不存在
     *
     * @return bool 是否已到账
     */
    private function refundToBalance(PaymentOrder $payment, PaymentRefund $refund): bool
    {
        $account = UserAccount::find($payment->user_id);

        if (!$account) {
            throw new RuntimeException('用户账户不存在，无法退回余额');
        }

        // 幂等：同一支付退款单已入账时直接返回，避免异常重试/并发导致重复入账
        if ($this->balanceRefundRecorded($refund)) {
            return true;
        }

        service(UserAccountService::class)->modifyAsset(
            account: $account,
            asset: AccountAssetType::Balance,
            amount: (string) $refund->amount,
            remark: "退款单号# {$refund->no}",
            source: $refund,
            type: UserAccountLogType::Refund,
            idempotencyKey: $this->balanceRefundKey($refund),
        );

        return true;
    }

    /**
     * 支付单全额退款后标记为已退款
     *
     * 部分退款保留 Paid 状态，由退款金额字段体现；全部退完才流转为 Refunded。
     *
     * @param  PaymentRefund  $refund  刚完成的退款单
     */
    private function markPaymentRefundedIfFullyRefunded(PaymentRefund $refund): void
    {
        $payment = $refund->paymentOrder;

        if (!$payment || $payment->status !== PaymentStatus::Paid) {
            return;
        }

        if (bccomp($this->refundableAmount($payment), '0.00', 2) !== 0) {
            return;
        }

        PaymentOrder::whereKey($payment->getKey())
            ->where('status', PaymentStatus::Paid)
            ->update(['status' => PaymentStatus::Refunded]);
    }

    /**
     * 余额退款幂等键
     *
     * @param  PaymentRefund  $refund  支付退款单
     *
     * @return string 幂等键
     */
    private function balanceRefundKey(PaymentRefund $refund): string
    {
        return sprintf('payment_refund:%s:refund', $refund->getKey());
    }

    /**
     * 余额退款是否已入账（按支付退款单号做幂等判定）
     *
     * @param  PaymentRefund  $refund  支付退款单
     *
     * @return bool 是否已入账
     */
    private function balanceRefundRecorded(PaymentRefund $refund): bool
    {
        return UserAccountLog::query()
            ->where('idempotency_key', $this->balanceRefundKey($refund))
            ->exists()
            || UserAccountLog::query()
                ->where('type', UserAccountLogType::Refund)
                ->where('source_type', $refund->getMorphClass())
                ->where('source_id', $refund->getKey())
                ->exists();
    }
}
