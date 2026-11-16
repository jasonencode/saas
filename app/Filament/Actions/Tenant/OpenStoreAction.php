<?php

namespace App\Filament\Actions\Tenant;

use App\Enums\Mall\AutoCompleteDays;
use App\Models\System\Tenant;
use App\Services\Mall\StoreService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;

class OpenStoreAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'openStore';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('开通商城');
        $this->icon(Heroicon::OutlinedShoppingBag);
        $this->color('success');

        // 权限 + 开通状态合并判定：两次 visible() 会互相覆盖，导致权限判断失效
        $this->visible(fn (Tenant $tenant): bool => userCan(self::getDefaultName(), $tenant)
            && !$tenant->storeConfigure?->isOpened());

        $this->requiresConfirmation();

        $this->modalHeading('开通商城');
        $this->modalDescription('确认即审批通过并开通商城，系统将记录审批人和开通配置。请填写以下必填项。');

        $this->fillForm(function (Tenant $tenant) {
            return [
                'store_name' => $tenant->storeConfigure->store_name ?? $tenant->name,
                'auto_complete_days' => $tenant->storeConfigure->auto_complete_days ?? AutoCompleteDays::Days7,
                'order_expired_minutes' => $tenant->storeConfigure->order_expired_minutes ?? 10,
            ];
        });

        $this->schema([
            TextInput::make('store_name')
                ->label('店铺名称')
                ->required()
                ->maxLength(255)
                ->placeholder('请输入店铺名称'),
            Select::make('auto_complete_days')
                ->label('自动完成天数')
                ->required()
                ->options(AutoCompleteDays::class),
            TextInput::make('order_expired_minutes')
                ->label('订单自动取消时间')
                ->required()
                ->integer()
                ->minValue(1)
                ->maxValue(1440)
                ->suffix('分钟'),
        ]);

        $this->action(function (Tenant $tenant, array $data): void {
            service(StoreService::class)->openStore($tenant, $data, Filament::auth()->user());

            $this->successNotificationTitle('商城开通成功');
            $this->success();
        });
    }
}
