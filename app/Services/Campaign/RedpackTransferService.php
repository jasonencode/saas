<?php

namespace App\Services\Campaign;

use App\Contracts\ServiceInterface;
use App\Enums\Campaign\LotteryPrizeStatus;
use App\Enums\Campaign\RedpackCodeStatus;
use App\Jobs\Campaign\SendLotteryRedpackJob;
use App\Jobs\Campaign\SendRedpackJob;
use App\Models\Campaign\LotteryPrizeRecord;
use App\Models\Campaign\RedpackCode;
use App\Models\Foundation\WechatPayment;
use App\Models\User\User;
use App\Services\Foundation\WechatPaymentService;
use EasyWeChat\Kernel\Exceptions\InvalidArgumentException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;
use Yansongda\Artful\Exception\ContainerException;
use Yansongda\Supports\Collection;

class RedpackTransferService implements ServiceInterface
{
    /**
     * 发起已抢占的转账，调用前持久化不可变的商户及接收者快照
     *
     * @param  array<string, mixed>  $extra  渠道参数
     *
     * @throws InvalidArgumentException
     * @throws Throwable
     * @throws ContainerException
     */
    public function send(RedpackCode|LotteryPrizeRecord $record, WechatPayment $payment, string $openid, int $amount, array $extra): void
    {
        $claimed = DB::transaction(function () use ($record, $payment, $openid, $amount, $extra): bool {
            $fresh = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (!$this->isSending($fresh) || $fresh->transfer !== null) {
                return false;
            }

            if ($payment->wechat?->app_id === null || $amount <= 0) {
                throw new RuntimeException('转账应用或金额未配置');
            }

            $fresh->update(['transfer' => [
                'payment_id' => $payment->id,
                'app_id' => $payment->wechat->app_id,
                'mch_id' => $payment->mch_id,
                'openid' => $openid,
                'amount' => $amount,
                'extra' => $extra,
                'state' => 'CREATED',
            ]]);

            return true;
        });

        if ($claimed) {
            $result = service(WechatPaymentService::class)->sendRedpack($payment, $openid, $amount, $record->bill_no, $extra);
            $this->applyResult($record, $result);
        }
    }

    /**
     * 查询发送中的原单；只有明确查无此单时才沿用原商户与原单号重试
     */
    public function reconcile(RedpackCode|LotteryPrizeRecord $record): void
    {
        DB::transaction(function () use ($record): void {
            $record = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (!$this->isSending($record)) {
                return;
            }

            $transfer = $record->transfer;

            if ($transfer === null) {
                $record->update(['status' => $record instanceof RedpackCode ? RedpackCodeStatus::Claimed : LotteryPrizeStatus::Pending]);
                DB::afterCommit(fn () => $record instanceof RedpackCode ? SendRedpackJob::dispatch($record) : SendLotteryRedpackJob::dispatch($record));

                return;
            }

            $payment = WechatPayment::withTrashed()->find($transfer['payment_id']);

            if ($payment === null || $payment->mch_id !== $transfer['mch_id'] || $payment->wechat?->app_id !== $transfer['app_id']) {
                throw new RuntimeException('原转账商户配置不匹配，需恢复原配置再查单');
            }

            $result = service(WechatPaymentService::class)->queryRedpack($payment, $record->bill_no);

            if ($result === null) {
                $result = service(WechatPaymentService::class)->sendRedpack($payment, $transfer['openid'], $transfer['amount'], $record->bill_no, $transfer['extra'], requireEnabled: false);
                $this->applyResult($record, $result);

                return;
            }

            $this->applyResult($record, $result, fromQuery: true);
        });
    }

    /**
     * 仅向收款本人返回微信确认收款参数
     *
     * @return array{app_id: string, mch_id: string, package_info: string}|null
     */
    public function confirmation(RedpackCode|LotteryPrizeRecord $record, ?User $user): ?array
    {
        $transfer = $record->transfer;

        if ($user === null || $record->user_id !== $user->getKey() || !$this->isSending($record)
            || ($transfer['state'] ?? null) !== 'WAIT_USER_CONFIRM' || empty($transfer['package_info'])) {
            return null;
        }

        return ['app_id' => $transfer['app_id'], 'mch_id' => $transfer['mch_id'], 'package_info' => $transfer['package_info']];
    }

    private function applyResult(RedpackCode|LotteryPrizeRecord $record, Collection $result, bool $fromQuery = false): void
    {
        DB::transaction(function () use ($record, $result, $fromQuery): void {
            $record = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (!$this->isSending($record)) {
                return;
            }

            $transfer = $record->transfer;
            $expected = ['out_bill_no' => $record->bill_no, 'appid' => $transfer['app_id'], 'openid' => $transfer['openid'], 'transfer_amount' => $transfer['amount']];

            foreach ($expected as $field => $value) {
                if (($fromQuery || $result->has($field)) && (string) $result->get($field) !== (string) $value) {
                    throw new RuntimeException('渠道转账身份或金额不匹配');
                }
            }

            if ($result->has('mch_id') && (string) $result->get('mch_id') !== (string) $transfer['mch_id']) {
                throw new RuntimeException('渠道转账商户不匹配');
            }

            $state = $result->get('state');
            $transfer['state'] = $state ?: 'UNKNOWN';

            if ($result->has('package_info')) {
                $transfer['package_info'] = $result->get('package_info');
            }

            $changes = ['transfer' => $transfer];

            if ($state === 'SUCCESS') {
                $changes['status'] = $record instanceof RedpackCode ? RedpackCodeStatus::Sent : LotteryPrizeStatus::Fulfilled;
                if ($record instanceof LotteryPrizeRecord) {
                    $changes['fulfilled_at'] = now();
                    $changes['fulfillment_note'] = '微信转账发放';
                }
            } elseif (in_array($state, ['FAIL', 'CANCELLED'], true)) {
                $changes['status'] = $record instanceof RedpackCode ? RedpackCodeStatus::Failed : LotteryPrizeStatus::Cancelled;
                if ($record instanceof LotteryPrizeRecord) {
                    $changes['fulfillment_note'] = '微信转账失败或取消：'.($result->get('fail_reason') ?: $state);
                }
            }

            $record->update($changes);
        });
    }

    private function isSending(RedpackCode|LotteryPrizeRecord $record): bool
    {
        return $record->status === ($record instanceof RedpackCode ? RedpackCodeStatus::Sending : LotteryPrizeStatus::Sending);
    }
}
