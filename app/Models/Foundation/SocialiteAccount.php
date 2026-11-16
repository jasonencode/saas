<?php

namespace App\Models\Foundation;

use App\Enums\Foundation\SocialiteProvider;
use App\Models\Model;
use App\Models\Traits\BelongsToTenant;
use App\Policies\Foundation\SocialiteAccountPolicy;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\SoftDeletes;
use Overtrue\Socialite\Contracts\ProviderInterface;
use Overtrue\Socialite\SocialiteManager;

#[Hidden(['app_secret'])]
#[Unguarded]
#[UsePolicy(SocialiteAccountPolicy::class)]
class SocialiteAccount extends Model
{
    use BelongsToTenant,
        SoftDeletes;

    protected function casts(): array
    {
        return [
            'provider' => SocialiteProvider::class,
            'app_secret' => 'encrypted',
        ];
    }

    /**
     * 获取社交账号配置
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return [
            strtolower($this->provider->value) => [
                'client_id' => $this->app_key,
                'client_secret' => $this->app_secret,
                ...($this->provider === SocialiteProvider::Alipay ? ['rsa_private_key' => $this->app_secret] : []),
            ],
        ];
    }

    /**
     * 创建三方平台 SDK，回调地址由调用方通过 withRedirectUrl() 设置。
     */
    public function getProvider(): ProviderInterface
    {
        return (new SocialiteManager($this->getConfig()))->create(strtolower($this->provider->value));
    }
}
