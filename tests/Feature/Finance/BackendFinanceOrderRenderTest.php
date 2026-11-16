<?php

namespace Tests\Feature\Finance;

use App\Filament\Backend\Clusters\Finance\Resources\RechargeOrders\Pages\ManageRechargeOrders;
use App\Filament\Backend\Clusters\Finance\Resources\WithdrawOrders\Pages\ManageWithdrawOrders;
use App\Models\System\Administrator;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 运营端充值/提现列表渲染冒烟
 */
class BackendFinanceOrderRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_backend_recharge_and_withdraw_pages_render(): void
    {
        $this->actingAs(Administrator::factory()->superAdmin()->create(), 'backend');
        Filament::setCurrentPanel('backend');

        Livewire::test(ManageRechargeOrders::class)->assertOk();
        Livewire::test(ManageWithdrawOrders::class)->assertOk();
    }
}
