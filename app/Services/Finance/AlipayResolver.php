<?php

namespace App\Services\Finance;

use App\Models\Finance\PaymentOrder;
use App\Models\Foundation\Alipay;
use RuntimeException;

/**
 * 支付宝配置解析
 *
 * 支付单锁定下单时使用的配置，支付/回调/退款统一从这里取，禁止跨租户回退。
 */
class AlipayResolver
{
    /**
     * 解析支付单对应的支付宝配置
     *
     * @param  PaymentOrder  $payment  支付单
     * @param  bool  $requireEnabled  是否要求配置启用（退款/回调可放宽）
     *
     * @throws RuntimeException 未配置支付宝或配置已停用
     */
    public static function forPayment(PaymentOrder $payment, bool $requireEnabled = true): Alipay
    {
        $config = null;

        if ($payment->alipay_id) {
            $config = Alipay::withTrashed()->whereKey($payment->alipay_id)->first();
        }

        if ($config && $payment->tenant_id !== null && (int) $config->tenant_id !== (int) $payment->tenant_id) {
            $config = null;
        }

        $config ??= self::forTenant($payment->tenant_id, $requireEnabled);

        if (!$config) {
            throw new RuntimeException('未配置支付宝支付');
        }

        if ($requireEnabled && !$config->isEnabled()) {
            throw new RuntimeException('支付宝配置已停用');
        }

        return $config;
    }

    /**
     * 解析租户的支付宝配置
     *
     * @param  int|null  $tenantId  租户 ID（为空时返回 null，禁止全表回退）
     * @param  bool  $requireEnabled  是否只取启用配置
     */
    public static function forTenant(?int $tenantId, bool $requireEnabled = true): ?Alipay
    {
        if ($tenantId === null) {
            return null;
        }

        return Alipay::query()
            ->where('tenant_id', $tenantId)
            ->when($requireEnabled, static fn ($query) => $query->where('status', true))
            ->orderByDesc('status')
            ->orderBy('id')
            ->first();
    }
}
