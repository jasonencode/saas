<?php

namespace Tests\Feature\Foundation;

use App\Enums\Foundation\SocialiteProvider;
use App\Models\Foundation\SocialiteAccount;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SocialiteAccountConfigTest extends TestCase
{
    #[DataProvider('providers')]
    public function test_configuration_builds_the_real_sdk_provider(SocialiteProvider $provider): void
    {
        $account = new SocialiteAccount([
            'provider' => $provider,
            'app_key' => 'app-id',
            'app_secret' => 'secret-value',
        ]);
        $name = strtolower($provider->value);
        $this->assertSame('app-id', $account->getConfig()[$name]['client_id']);
        $sdk = $account->getProvider();
        $this->assertSame('app-id', $sdk->getConfig()->get('client_id'));
        $this->assertSame('secret-value', $sdk->getConfig()->get('client_secret'));
        $this->assertArrayNotHasKey('app_secret', $account->attributesToArray());
    }

    public static function providers(): array
    {
        return array_map(static fn (SocialiteProvider $provider): array => [$provider], SocialiteProvider::cases());
    }
}
