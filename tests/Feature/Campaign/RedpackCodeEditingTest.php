<?php

namespace Tests\Feature\Campaign;

use App\Enums\Campaign\RedpackCodeStatus;
use App\Enums\System\AvailableModule;
use App\Filament\Backend\Clusters\Campaign\Resources\Redpacks\Pages\ViewRedpack as BackendViewRedpack;
use App\Filament\Backend\Clusters\Campaign\Resources\Redpacks\RelationManagers\CodesRelationManager as BackendCodes;
use App\Filament\Tenant\Clusters\Campaign\Resources\Redpacks\Pages\ViewRedpack as TenantViewRedpack;
use App\Filament\Tenant\Clusters\Campaign\Resources\Redpacks\RelationManagers\CodesRelationManager as TenantCodes;
use App\Models\Campaign\Redpack;
use App\Models\System\Administrator;
use App\Models\System\AdminRolePermission;
use App\Models\System\Tenant;
use App\Policies\Campaign\RedpackCodePolicy;
use App\Policies\Campaign\RedpackPolicy;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\GrantsPermissions;
use Tests\TestCase;

class RedpackCodeEditingTest extends TestCase
{
    use GrantsPermissions;
    use RefreshDatabase;

    public static function panels(): array
    {
        return ['backend' => ['backend'], 'tenant' => ['tenant']];
    }

    #[DataProvider('panels')]
    public function test_amount_cannot_be_changed_and_delete_action_is_absent(string $panel): void
    {
        [$manager, $page, $redpack] = $this->fixture($panel, true);
        $code = $redpack->codes()->create(['amount' => '12.00', 'status' => RedpackCodeStatus::Active]);

        Livewire::test($manager, ['ownerRecord' => $redpack, 'pageClass' => $page])
            ->assertTableActionDoesNotExist('delete')
            ->callTableAction('edit', $code, data: [
                'status' => RedpackCodeStatus::Disabled->value,
                'amount' => '999.00',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('12.00', $code->fresh()->amount);
        $this->assertSame(RedpackCodeStatus::Disabled, $code->fresh()->status);
    }

    #[DataProvider('panels')]
    public function test_edit_requires_redpack_code_permission(string $panel): void
    {
        [$manager, $page, $redpack] = $this->fixture($panel, false);
        $code = $redpack->codes()->create(['amount' => '12.00', 'status' => RedpackCodeStatus::Active]);

        $component = Livewire::test($manager, ['ownerRecord' => $redpack, 'pageClass' => $page]);

        $this->assertFalse($component->instance()->canEdit($code));
        $this->assertSame('12.00', $code->fresh()->amount);
    }

    private function fixture(string $panel, bool $withCodePermission): array
    {
        $tenant = Tenant::factory()->create([
            'config' => ['modules' => [AvailableModule::Campaign->value]],
        ]);
        $admin = $panel === 'tenant'
            ? Administrator::factory()->tenantAdmin()->create(['id' => 2])
            : Administrator::factory()->create(['id' => 2]);
        $admin->tenants()->attach($tenant);
        Filament::setCurrentPanel($panel);
        Filament::setTenant($panel === 'tenant' ? $tenant : null, isQuiet: true);
        $this->actingAs($admin, $panel);
        $this->grantPolicyPermissions($admin, [RedpackPolicy::class, RedpackCodePolicy::class]);
        if (!$withCodePermission) {
            AdminRolePermission::where('policy', RedpackCodePolicy::class)
                ->where('method', 'update')
                ->delete();
        }
        $redpack = Redpack::factory()->create(['tenant_id' => $tenant->getKey()]);

        return [
            $panel === 'tenant' ? TenantCodes::class : BackendCodes::class,
            $panel === 'tenant' ? TenantViewRedpack::class : BackendViewRedpack::class,
            $redpack,
        ];
    }
}
