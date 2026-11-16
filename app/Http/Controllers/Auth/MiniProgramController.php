<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Foundation\SocialiteProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\MiniProgramLoginRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Responses\AuthResponse;
use App\Models\Foundation\Socialite;
use App\Models\Foundation\SocialiteAccount;
use App\Models\Foundation\WechatMini;
use App\Models\System\Tenant;
use App\Models\User\User;
use App\Support\TenantResolver\TenantResolver;
use EasyWeChat\Kernel\Exceptions\HttpException;
use EasyWeChat\MiniApp\Application;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class MiniProgramController extends Controller
{
    /**
     * 微信小程序手机号登录
     *
     * 仅使用当前租户、小程序账号下已验证的 openid 绑定登录。
     * 手机号及历史 mp_ 用户名不能作为绑定依据，避免预注册账号被误登录。
     *
     * @param  MiniProgramLoginRequest  $request  小程序登录请求
     *
     * @return JsonResponse 登录结果
     */
    public function phone(MiniProgramLoginRequest $request): JsonResponse
    {
        $code = $request->validated('code');
        $loginCode = $request->validated('login_code');

        $tenant = TenantResolver::current();
        $wechatMini = $tenant ? WechatMini::where('tenant_id', $tenant->getKey())
            ->where('status', true)->orderBy('id')->first() : null;

        if (!$wechatMini) {
            return ApiResponse::error('租户未配置微信小程序');
        }

        $miniApp = app(Application::class, ['config' => $wechatMini->getConfig()]);

        try {
            // wx.login 凭证换取 openid（用户在该小程序下的唯一标识）
            $session = $miniApp->getUtils()->codeToSession($loginCode);
            $phoneInfo = $miniApp->getUtils()->getPhoneNumber($code);
        } catch (HttpException $e) {
            return ApiResponse::error('微信登录失败');
        }

        $openid = $session['openid'] ?? null;
        $phoneNumber = $phoneInfo['phone_info']['purePhoneNumber'] ?? null;
        if (!is_string($openid) || blank($openid) || !is_string($phoneNumber) || blank($phoneNumber)) {
            return ApiResponse::error('微信登录失败');
        }

        $user = DB::transaction(static function () use ($wechatMini, $openid, $session): User {
            Tenant::whereKey($wechatMini->tenant_id)->lockForUpdate()->firstOrFail();
            $mini = WechatMini::whereKey($wechatMini->getKey())->where('status', true)->lockForUpdate()->firstOrFail();
            $account = SocialiteAccount::firstOrCreate([
                'tenant_id' => $mini->tenant_id,
                'provider' => SocialiteProvider::WeChat,
                'app_key' => $mini->app_id,
            ], ['name' => $mini->name, 'app_secret' => $mini->app_secret]);
            SocialiteAccount::whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $binding = Socialite::where('tenant_id', $mini->tenant_id)
                ->where('account_id', $account->getKey())->where('provider_id', $openid)->first();
            if ($binding) {
                $user = User::find($binding->user_id);
                if (!$user) {
                    throw new RuntimeException('微信绑定账号不可用，请联系管理员');
                }

                return $user;
            }
            $user = User::create(['username' => 'mp_'.Str::ulid(), 'password' => null]);
            Socialite::create([
                'tenant_id' => $mini->tenant_id,
                'account_id' => $account->getKey(),
                'provider' => SocialiteProvider::WeChat,
                'provider_id' => $openid,
                'union_id' => $session['unionid'] ?? null,
                'user_id' => $user->getKey(),
            ]);

            return $user;
        });

        event(new Login('sanctum', $user, false));

        return ApiResponse::success(AuthResponse::make($user), '登录成功');
    }
}
