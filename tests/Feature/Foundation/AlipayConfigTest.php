<?php

namespace Tests\Feature\Foundation;

use App\Enums\Finance\PaymentGateway;
use App\Models\Finance\PaymentOrder;
use App\Models\Foundation\Alipay;
use App\Models\System\Tenant;
use App\Models\User\User;
use App\Services\Finance\AlipayResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 支付宝证书配置与租户解析
 */
class AlipayConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_builds_cert_mode_paths_from_stored_pem(): void
    {
        $alipay = $this->makeAlipay();

        $config = $alipay->getConfig();
        $values = $config['alipay']['default'];

        $this->assertSame($alipay->app_id, $values['app_id']);
        $this->assertSame($alipay->private_key, $values['app_secret_cert']);
        $this->assertFileExists($values['app_public_cert_path']);
        $this->assertFileExists($values['alipay_public_cert_path']);
        $this->assertFileExists($values['alipay_root_cert_path']);
        $this->assertSame('app-cert', file_get_contents($values['app_public_cert_path']));

        $alipay->cleanupTempFiles();

        $this->assertFileDoesNotExist($values['app_public_cert_path']);
    }

    public function test_is_configured_requires_all_certificates(): void
    {
        $alipay = $this->makeAlipay();

        $this->assertTrue($alipay->isConfigured());

        $alipay->forceFill(['alipay_root_cert' => null])->save();

        $this->assertFalse($alipay->isConfigured());
    }

    public function test_resolver_never_falls_back_across_tenants(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();

        $alipay = $this->makeAlipay($tenant);

        $this->assertTrue(AlipayResolver::forTenant($tenant->getKey())->is($alipay));
        $this->assertNull(AlipayResolver::forTenant($otherTenant->getKey()));
        $this->assertNull(AlipayResolver::forTenant(null));
    }

    public function test_payment_resolver_locks_the_config_used_at_creation(): void
    {
        $tenant = Tenant::factory()->create();
        $alipay = $this->makeAlipay($tenant);

        $payment = PaymentOrder::create([
            'tenant_id' => $tenant->getKey(),
            'user_id' => User::factory()->create()->getKey(),
            'gateway' => PaymentGateway::Alipay,
            'amount' => '10.00',
            'expired_at' => now()->addHour(),
            'alipay_id' => $alipay->getKey(),
        ]);

        $this->assertTrue(AlipayResolver::forPayment($payment)->is($alipay));
    }

    private function makeAlipay(?Tenant $tenant = null): Alipay
    {
        return Alipay::create([
            'tenant_id' => ($tenant ?? Tenant::factory()->create())->getKey(),
            'name' => '测试支付宝',
            'app_id' => '2021000000000001',
            'private_key' => 'test-private-key',
            'app_public_cert' => 'app-cert',
            'alipay_public_cert' => 'alipay-cert',
            'alipay_root_cert' => 'root-cert',
            'status' => true,
        ]);
    }
}
