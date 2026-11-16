<?php

namespace Tests\Feature\Foundation;

use App\Filament\Backend\Clusters\Foundation\Resources\Alipays\Pages\ManageAlipays;
use App\Models\Foundation\Alipay;
use App\Models\System\Administrator;
use App\Models\System\Tenant;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AlipaySecretEditingTest extends TestCase
{
    use RefreshDatabase;

    public static function secretEdits(): array
    {
        return [
            'blank retains old key' => ['', 'existing-key'],
            'null retains old key' => [null, 'existing-key'],
            'new key replaces old key' => ['replacement-key', 'replacement-key'],
        ];
    }

    #[DataProvider('secretEdits')]
    public function test_edit_preserves_or_replaces_secret(?string $value, string $expected): void
    {
        Filament::setCurrentPanel('backend');
        $this->actingAs(Administrator::factory()->superAdmin()->create(), 'backend');
        $alipay = Alipay::create([
            'tenant_id' => Tenant::factory()->create()->getKey(),
            'name' => '支付宝',
            'app_id' => '2021000000000001',
            'private_key' => 'existing-key',
            'app_public_cert' => 'app-cert',
            'alipay_public_cert' => 'alipay-cert',
            'alipay_root_cert' => 'root-cert',
            'status' => true,
        ]);

        $component = Livewire::test(ManageAlipays::class)->mountTableAction('edit', $alipay);
        $this->assertArrayNotHasKey('private_key', $alipay->attributesToArray());

        $component->setTableActionData(['private_key' => $value])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame($expected, $alipay->fresh()->private_key);
        $this->assertNotSame($expected, $alipay->fresh()->getRawOriginal('private_key'));
    }
}
