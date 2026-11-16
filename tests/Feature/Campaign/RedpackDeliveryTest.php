<?php

namespace Tests\Feature\Campaign;

use App\Enums\Campaign\LotteryPrizeStatus;
use App\Enums\Campaign\LotteryPrizeType;
use App\Enums\Campaign\RedpackCodeStatus;
use App\Enums\Foundation\SocialiteProvider;
use App\Jobs\Campaign\SendLotteryRedpackJob;
use App\Jobs\Campaign\SendRedpackJob;
use App\Models\Campaign\Lottery;
use App\Models\Campaign\LotteryPrize;
use App\Models\Campaign\LotteryPrizeRecord;
use App\Models\Campaign\Redpack;
use App\Models\Campaign\RedpackCode;
use App\Models\Foundation\SocialiteAccount;
use App\Models\Foundation\Wechat;
use App\Models\Foundation\WechatPayment;
use App\Models\System\Tenant;
use App\Models\User\User;
use App\Services\Foundation\WechatPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;
use Yansongda\Supports\Collection;

class RedpackDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_stale_redpack_jobs_send_only_once(): void
    {
        [$code] = $this->fixture();
        $first = new SendRedpackJob($code->fresh());
        $second = new SendRedpackJob($code->fresh());

        $nested = false;
        $this->mock(WechatPaymentService::class, function (MockInterface $mock) use ($second, &$nested): void {
            $mock->shouldReceive('sendRedpack')->once()->andReturnUsing(function () use ($second, &$nested): Collection {
                if (!$nested) {
                    $nested = true;
                    $second->handle();
                }

                return new Collection(['state' => 'SUCCESS']);
            });
        });

        $first->handle();
        $second->handle();
        $this->assertSame(RedpackCodeStatus::Sent, $code->fresh()->status);
        $this->assertNotNull($code->fresh()->bill_no);
    }

    public function test_stale_lottery_jobs_send_only_once(): void
    {
        [$record] = $this->fixture(lottery: true);
        $first = new SendLotteryRedpackJob($record->fresh());
        $second = new SendLotteryRedpackJob($record->fresh());

        $nested = false;
        $this->mock(WechatPaymentService::class, function (MockInterface $mock) use ($second, &$nested): void {
            $mock->shouldReceive('sendRedpack')->once()->andReturnUsing(function () use ($second, &$nested): Collection {
                if (!$nested) {
                    $nested = true;
                    $second->handle();
                }

                return new Collection(['state' => 'SUCCESS']);
            });
        });

        $first->handle();
        $second->handle();
        $this->assertSame(LotteryPrizeStatus::Fulfilled, $record->fresh()->status);
        $this->assertNotNull($record->fresh()->bill_no);
    }

    public function test_jobs_match_binding_to_activity_tenant_and_merchant_app(): void
    {
        foreach ([false, true] as $lottery) {
            [$record, $payment] = $this->fixture($lottery);
            $binding = $record->user->socialites()->firstOrFail();
            $attributes = $binding->getAttributes();
            $binding->delete();
            unset($attributes['id']);
            $record->user->socialites()->create(array_replace($attributes, ['tenant_id' => $payment->tenant_id + 100, 'provider_id' => 'wrong-tenant']));
            $otherAccount = SocialiteAccount::create(['tenant_id' => $payment->tenant_id, 'provider' => SocialiteProvider::WeChat, 'name' => '其他应用', 'app_key' => 'wrong-app', 'app_secret' => 'test']);
            $record->user->socialites()->create(array_replace($attributes, ['account_id' => $otherAccount->id, 'provider_id' => 'wrong-app']));
            $record->user->socialites()->create($attributes);

            $this->mock(WechatPaymentService::class, function (MockInterface $mock) use ($payment): void {
                $mock->shouldReceive('sendRedpack')->once()->withArgs(fn ($merchant, $openid): bool => $merchant->is($payment) && $openid === 'openid-'.$payment->tenant_id)->andReturn(new Collection(['state' => 'SUCCESS']));
            });

            ($lottery ? new SendLotteryRedpackJob($record) : new SendRedpackJob($record))->handle();
            $this->assertSame($lottery ? LotteryPrizeStatus::Fulfilled : RedpackCodeStatus::Sent, $record->fresh()->status);
        }
    }

    public function test_jobs_do_not_fall_back_to_another_tenant_binding(): void
    {
        foreach ([false, true] as $lottery) {
            [$record, $payment] = $this->fixture($lottery);
            $record->user->socialites()->update(['tenant_id' => $payment->tenant_id + 100]);
            $this->mock(WechatPaymentService::class, fn (MockInterface $mock) => $mock->shouldNotReceive('sendRedpack'));
            ($lottery ? new SendLotteryRedpackJob($record) : new SendRedpackJob($record))->handle();
            $this->assertSame($lottery ? LotteryPrizeStatus::Pending : RedpackCodeStatus::Failed, $record->fresh()->status);
        }
    }

    /**
     * @return array{0: RedpackCode|LotteryPrizeRecord, 1: WechatPayment}
     */
    private function fixture(bool $lottery = false): array
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();
        $wechat = Wechat::create(['tenant_id' => $tenant->id, 'name' => '测试公众号', 'app_id' => 'appid-'.$tenant->id, 'app_secret' => 'test-only', 'status' => true]);
        $account = SocialiteAccount::create(['tenant_id' => $tenant->id, 'provider' => SocialiteProvider::WeChat, 'name' => '测试绑定', 'app_key' => $wechat->app_id, 'app_secret' => 'test-only']);
        $user->socialites()->create(['tenant_id' => $tenant->id, 'account_id' => $account->id, 'provider_id' => 'openid-'.$tenant->id]);
        $payment = WechatPayment::create(['tenant_id' => $tenant->id, 'wechat_id' => $wechat->id, 'name' => '测试商户', 'mch_id' => 'mch-'.$tenant->id, 'secret' => 'test-only', 'status' => true]);

        if (!$lottery) {
            $redpack = Redpack::factory()->create(['tenant_id' => $tenant->id]);
            $record = $redpack->codes()->create(['amount' => '8.88', 'user_id' => $user->id, 'status' => RedpackCodeStatus::Claimed]);
        } else {
            $activity = Lottery::factory()->create(['tenant_id' => $tenant->id]);
            $prize = LotteryPrize::factory()->create(['lottery_id' => $activity->id, 'type' => LotteryPrizeType::Redpack, 'prize_config' => ['amount' => '8.88']]);
            $draw = $activity->draws()->create(['user_id' => $user->id, 'lottery_prize_id' => $prize->id, 'draw_cost_type' => 'free', 'draw_cost_amount' => 0]);
            $record = $draw->prizeRecord()->create(['lottery_id' => $activity->id, 'user_id' => $user->id, 'lottery_prize_id' => $prize->id, 'type' => LotteryPrizeType::Redpack, 'prize_detail' => ['amount' => '8.88'], 'status' => LotteryPrizeStatus::Pending]);
        }

        return [$record, $payment];
    }
}
