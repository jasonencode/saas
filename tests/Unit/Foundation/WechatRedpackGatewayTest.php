<?php

namespace Tests\Unit\Foundation;

use App\Models\Foundation\Wechat;
use App\Models\Foundation\WechatPayment;
use App\Services\Foundation\WechatPaymentService;
use Mockery;
use Tests\TestCase;
use Yansongda\Artful\Exception\InvalidResponseException;
use Yansongda\Pay\Provider\Wechat as WechatProvider;
use Yansongda\Supports\Collection;

class WechatRedpackGatewayTest extends TestCase
{
    public function test_send_uses_single_merchant_transfer_action(): void
    {
        $payment = new WechatPayment;
        $payment->setRelation('wechat', new Wechat(['app_id' => 'wx-test']));
        $wechat = Mockery::mock(WechatProvider::class);
        $wechat->shouldReceive('transfer')->once()->withArgs(fn (array $params): bool => $params['_action'] === 'mch_transfer' && $params['out_bill_no'] === 'RP-TEST' && $params['transfer_amount'] === 888 && $params['appid'] === 'wx-test')->andReturn(new Collection(['state' => 'WAIT_USER_CONFIRM']));
        $service = Mockery::mock(WechatPaymentService::class)->makePartial();
        $service->shouldReceive('initPayment')->once()->with($payment, true)->andReturn($wechat);
        $this->assertSame('WAIT_USER_CONFIRM', $service->sendRedpack($payment, 'openid', 888, 'RP-TEST')->get('state'));
    }

    public function test_query_uses_original_bill_and_only_missing_resource_returns_null(): void
    {
        $payment = new WechatPayment;
        $wechat = Mockery::mock(WechatProvider::class);
        $missing = new InvalidResponseException(extra: new Collection(['code' => 'RESOURCE_NOT_EXISTS']));
        $other = new InvalidResponseException(extra: new Collection(['code' => 'SYSTEM_ERROR']));
        $wechat->shouldReceive('query')->twice()->with(['_action' => 'mch_transfer', 'out_bill_no' => 'RP-TEST'])->andThrowExceptions([$missing, $other]);
        $service = Mockery::mock(WechatPaymentService::class)->makePartial();
        $service->shouldReceive('initPayment')->twice()->with($payment, false)->andReturn($wechat);
        $this->assertNull($service->queryRedpack($payment, 'RP-TEST'));
        $this->expectException(InvalidResponseException::class);
        $service->queryRedpack($payment, 'RP-TEST');
    }
}
