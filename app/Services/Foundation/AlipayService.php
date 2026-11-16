<?php

namespace App\Services\Foundation;

use App\Contracts\ServiceInterface;
use App\Models\Foundation\Alipay as AlipayModel;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Yansongda\Pay\Pay;
use Yansongda\Pay\Provider\Alipay;

class AlipayService implements ServiceInterface
{
    /**
     * 初始化支付宝
     *
     * @param  AlipayModel  $payment  支付宝配置
     * @param  bool  $requireEnabled  是否要求配置启用（退款/回调可放宽）
     *
     * @throws InvalidArgumentException 配置错误
     *
     * @return Alipay 支付宝实例
     */
    public function initPayment(AlipayModel $payment, bool $requireEnabled = true): Alipay
    {
        if ($requireEnabled && !$payment->isEnabled()) {
            throw new InvalidArgumentException('支付宝配置已停用');
        }

        if (!$payment->isConfigured()) {
            throw new InvalidArgumentException('支付宝证书配置不完整');
        }

        Pay::config($payment->getConfig());

        return Pay::alipay();
    }

    /**
     * 发起网页支付
     *
     * @param  AlipayModel  $payment  支付宝配置
     * @param  string  $orderNo  商户订单号
     * @param  string  $amount  支付金额（元）
     * @param  string  $subject  订单标题
     * @param  string  $notifyUrl  异步回调地址
     * @param  string|null  $returnUrl  同步跳转地址
     *
     * @throws Throwable 下单失败
     *
     * @return array{pay_url: string|null, pay_html: string|null} 跳转地址或自动提交表单
     */
    public function pay(
        AlipayModel $payment,
        string $orderNo,
        string $amount,
        string $subject,
        string $notifyUrl,
        ?string $returnUrl = null,
    ): array {
        $alipay = $this->initPayment($payment);

        $response = $alipay->web([
            'out_trade_no' => $orderNo,
            'total_amount' => $amount,
            'subject' => $subject,
            '_notify_url' => $notifyUrl,
            '_return_url' => $returnUrl,
        ]);

        $location = method_exists($response, 'getHeaderLine') ? $response->getHeaderLine('Location') : '';
        $body = method_exists($response, 'getBody') ? (string) $response->getBody() : '';

        return [
            'pay_url' => $location !== '' ? $location : null,
            'pay_html' => $location === '' ? ($body !== '' ? $body : null) : null,
        ];
    }

    /**
     * 验签并解析异步回调
     *
     * @param  AlipayModel  $payment  支付宝配置
     *
     * @throws Throwable 验签失败
     *
     * @return array<string, mixed> 回调业务字段
     */
    public function handleNotify(AlipayModel $payment): array
    {
        $alipay = $this->initPayment($payment, requireEnabled: false);

        return $alipay->callback()->toArray();
    }

    /**
     * 原路退款
     *
     * @param  AlipayModel  $payment  支付宝配置
     * @param  string  $outTradeNo  原商户订单号
     * @param  string  $outRequestNo  退款请求号（幂等键）
     * @param  string  $amount  退款金额（元）
     * @param  string|null  $reason  退款原因
     *
     * @throws RuntimeException 通道未受理
     *
     * @return array{channel_no: string|null, completed: bool} 渠道退款单号与是否到账
     */
    public function refund(
        AlipayModel $payment,
        string $outTradeNo,
        string $outRequestNo,
        string $amount,
        ?string $reason = null,
    ): array {
        $alipay = $this->initPayment($payment, requireEnabled: false);

        $result = $alipay->refund([
            'out_trade_no' => $outTradeNo,
            'refund_amount' => $amount,
            'out_request_no' => $outRequestNo,
            'refund_reason' => $reason,
        ])->toArray();

        if ((string) ($result['code'] ?? '') !== '10000') {
            throw new RuntimeException('支付宝退款未受理：'.json_encode($result, JSON_UNESCAPED_UNICODE));
        }

        return [
            'channel_no' => $result['trade_no'] ?? null,
            // fund_change=Y 表示资金已实际退回；N 表示重复请求但已退款成功
            'completed' => in_array($result['fund_change'] ?? null, ['Y', 'N'], true),
        ];
    }
}
