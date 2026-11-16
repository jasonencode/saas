<?php

namespace Tests\Feature\Auth;

use App\Enums\Foundation\SocialiteProvider;
use App\Models\Foundation\Socialite;
use App\Models\Foundation\SocialiteAccount;
use App\Models\Foundation\WechatMini;
use App\Models\System\Tenant;
use App\Models\User\User;
use EasyWeChat\MiniApp\Application;
use EasyWeChat\MiniApp\Utils;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\PersonalAccessToken;
use Mockery;
use Tests\TestCase;

class MiniProgramLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_requires_login_code(): void
    {
        $this->postJson('/api/auth/mini/phone', [
            'code' => 'phone-code',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('login_code');
    }

    public function test_login_requires_phone_code(): void
    {
        $this->postJson('/api/auth/mini/phone', [
            'login_code' => 'login-code',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    public function test_login_fails_when_mini_program_not_configured(): void
    {
        $this->postJson('/api/auth/mini/phone', [
            'code' => 'phone-code',
            'login_code' => 'login-code',
        ])->assertBadRequest()
            ->assertJson(['message' => '租户未配置微信小程序']);
    }

    public function test_login_does_not_take_over_a_preregistered_phone_or_openid_username(): void
    {
        Event::fake([Login::class]);
        $tenant = Tenant::factory()->create(['status' => true]);
        $mini = $this->mini($tenant, 'wx-own');
        $attacker = User::factory()->create(['username' => '13800138000']);
        $legacy = User::factory()->create(['username' => 'mp_test-openid']);
        $this->fakeWechat($mini);

        $response = $this->withHeader('X-Tenant-Id', $tenant->getKey())->postJson('/api/auth/mini/phone', [
            'code' => 'phone-code', 'login_code' => 'login-code',
        ])->assertOk();
        $user = PersonalAccessToken::findToken($response->json('token'))->tokenable;
        Event::assertDispatched(Login::class, static fn (Login $event): bool => $event->user->getKey() === $user->getKey());
        $this->assertNotEquals($attacker->getKey(), $user->getKey());
        $this->assertNotEquals($legacy->getKey(), $user->getKey());
        $binding = Socialite::where('user_id', $user->getKey())->sole();
        $this->assertSame($tenant->getKey(), $binding->tenant_id);
        $this->assertSame(SocialiteProvider::WeChat, $binding->provider);
        $this->assertSame('test-openid', $binding->provider_id);
        $this->assertSame('wx-own', $binding->account->app_key);

        Context::forget('tenant');
        $again = $this->postJson('/api/auth/mini/phone', ['code' => 'phone-code', 'login_code' => 'login-code'])->assertOk();
        $this->assertSame($user->getKey(), PersonalAccessToken::findToken($again->json('token'))->tokenable_id);
        $this->assertSame(1, Socialite::where('account_id', $binding->account_id)->count());
    }

    public function test_configuration_and_openid_are_scoped_to_the_current_tenant(): void
    {
        $other = Tenant::factory()->create(['status' => true]);
        $this->mini($other, 'wx-other');
        $tenant = Tenant::factory()->create(['status' => true]);
        $mini = $this->mini($tenant, 'wx-own');
        $account = SocialiteAccount::create(['tenant_id' => $other->getKey(), 'provider' => SocialiteProvider::WeChat, 'name' => '其他', 'app_key' => 'wx-other', 'app_secret' => 'secret']);
        $otherUser = User::factory()->create();
        Socialite::create(['tenant_id' => $other->getKey(), 'account_id' => $account->getKey(), 'user_id' => $otherUser->getKey(), 'provider_id' => 'test-openid']);
        $this->fakeWechat($mini);

        $response = $this->withHeader('X-Tenant-Id', $tenant->getKey())->postJson('/api/auth/mini/phone', [
            'code' => 'phone-code', 'login_code' => 'login-code',
        ])->assertOk();
        $this->assertNotEquals($otherUser->getKey(), PersonalAccessToken::findToken($response->json('token'))->tokenable_id);
    }

    public function test_disabled_and_unscoped_configuration_cannot_be_used(): void
    {
        $tenant = Tenant::factory()->create(['status' => true]);
        $this->mini($tenant, 'wx-disabled')->update(['status' => false]);
        $this->withHeader('X-Tenant-Id', $tenant->getKey())->postJson('/api/auth/mini/phone', [
            'code' => 'phone-code', 'login_code' => 'login-code',
        ])->assertBadRequest()->assertJson(['message' => '租户未配置微信小程序']);
        Context::forget('tenant');
        $this->flushHeaders()->postJson('/api/auth/mini/phone', ['code' => 'phone-code', 'login_code' => 'login-code'])
            ->assertBadRequest()->assertJson(['message' => '租户未配置微信小程序']);
    }

    private function mini(Tenant $tenant, string $appId): WechatMini
    {
        return WechatMini::create(['tenant_id' => $tenant->getKey(), 'app_id' => $appId, 'app_secret' => 'secret', 'name' => '小程序', 'status' => true]);
    }

    private function fakeWechat(WechatMini $mini): void
    {
        $utils = Mockery::mock(Utils::class);
        $utils->shouldReceive('codeToSession')->with('login-code')->andReturn(['openid' => 'test-openid', 'unionid' => 'union-id']);
        $utils->shouldReceive('getPhoneNumber')->with('phone-code')->andReturn(['phone_info' => ['purePhoneNumber' => '13800138000']]);
        $application = Mockery::mock(Application::class);
        $application->shouldReceive('getUtils')->andReturn($utils);
        $this->app->bind(Application::class, function ($app, array $parameters) use ($application, $mini) {
            $this->assertSame($mini->getConfig(), $parameters['config']);

            return $application;
        });
    }
}
