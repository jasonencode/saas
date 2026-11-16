<?php

namespace App\Services\Mall;

use App\Contracts\ServiceInterface;
use App\Enums\Mall\ApplyStatus;
use App\Models\Mall\ReturnAddress;
use App\Models\Mall\StoreApply;
use App\Models\Mall\StoreConfigure;
use App\Models\System\Tenant;
use App\Services\System\EventLogService;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Throwable;

class StoreService implements ServiceInterface
{
    /**
     * 开通商城
     *
     * 为指定租户创建或激活店铺配置，开启商城功能。
     *
     * @param  Tenant  $tenant  租户
     * @param  array  $config  店铺配置（store_name, auto_complete_days, order_expired_minutes 等）
     *
     * @return StoreConfigure 店铺配置
     */
    public function openStore(Tenant $tenant, array $config = [], ?Authenticatable $operator = null): StoreConfigure
    {
        $operator ??= Filament::getCurrentPanel() ? Filament::auth()->user() : null;
        if (!$operator) {
            throw new RuntimeException('开通商城需要审批人');
        }
        Gate::forUser($operator)->authorize('openStore', $tenant);

        return DB::transaction(static function () use ($tenant, $config, $operator): StoreConfigure {
            Tenant::whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $configure = StoreConfigure::where('tenant_id', $tenant->getKey())->first();
            if ($configure?->isOpened()) {
                return $configure;
            }
            $configure = StoreConfigure::updateOrCreate(
                ['tenant_id' => $tenant->getKey()],
                [...$config, 'enabled' => true],
            );
            $log = service(EventLogService::class)->write(
                'store.opened',
                '确认审批并开通商城',
                $operator,
                $configure,
                payload: ['tenant_id' => $tenant->getKey(), 'approval' => 'direct_confirmation', 'config' => $config],
            );
            if (!$log) {
                throw new RuntimeException('开通审批日志写入失败');
            }

            return $configure;
        });
    }

    /**
     * 关闭商城
     *
     * 关闭指定租户的商城功能。
     *
     * @param  Tenant  $tenant  租户
     */
    public function closeStore(Tenant $tenant): bool
    {
        $tenant->storeConfigure->enabled = false;

        return $tenant->storeConfigure->save();
    }

    /**
     * 设置默认退货地址
     *
     * @throws Throwable
     */
    public function setDefaultReturnAddress(ReturnAddress $address): void
    {
        DB::transaction(static function () use ($address) {
            ReturnAddress::where('tenant_id', $address->tenant_id)
                ->where('is_default', true)
                ->update(['is_default' => false]);

            $address->is_default = true;
            $address->save();
        });
    }

    /**
     * 创建店铺申请
     *
     * 同一租户若已有「申请中」的记录则拒绝重复提交；若上次申请被拒绝，
     * 则新建一条申请记录（保留被拒绝的记录作为审计轨迹）。新申请状态置为 Pending。
     *
     * @param  Tenant  $tenant  租户
     * @param  array  $data  申请数据（store_name, contactor, phone, front, back, license 等）
     *
     * @throws Throwable 事务异常
     *
     * @return StoreApply 申请记录
     */
    public function createApply(Tenant $tenant, array $data): StoreApply
    {
        $data['tenant_id'] = $tenant->getKey();
        $data['status'] = ApplyStatus::Pending;

        return DB::transaction(static function () use ($tenant, $data): StoreApply {
            $existing = StoreApply::whereBelongsTo($tenant)
                ->latest()
                ->first();

            if ($existing && $existing->status === ApplyStatus::Pending) {
                throw new \DomainException('当前已有正在审核的申请，请勿重复提交。');
            }

            return StoreApply::create($data);
        });
    }

    /**
     * 审核店铺申请
     *
     * 审核通过时同步创建/激活该租户的店铺配置，作为商城是否已开通的总开关。
     *
     * @param  StoreApply  $apply  申请记录
     * @param  ApplyStatus|string  $status  审核状态
     * @param  string|null  $reason  审核原因/备注
     * @param  Authenticatable|null  $approver  审核人
     *
     * @throws Throwable 事务异常
     */
    public function auditApply(StoreApply $apply, ApplyStatus|string $status, ?string $reason = null, ?Authenticatable $approver = null): void
    {
        $approver = $approver ?: Filament::auth()->user();

        $apply->status = $status;
        if ($status === ApplyStatus::Rejected->value || $status === ApplyStatus::Rejected) {
            $apply->reason = $reason;
        } else {
            $apply->remark = $reason;
        }

        if ($approver) {
            $apply->approver_type = $approver->getMorphClass();
            $apply->approver_id = $approver->getKey();
        }

        DB::transaction(static function () use ($apply, $status): void {
            $apply->save();

            // 审核通过：创建或激活店铺配置，同步申请的店铺名称
            if ($status === ApplyStatus::Approved || $status === ApplyStatus::Approved->value) {
                StoreConfigure::updateOrCreate(
                    [
                        'tenant_id' => $apply->tenant_id,
                    ],
                    [
                        'enabled' => true,
                        'store_name' => $apply->store_name,
                    ],
                );
            }
        });
    }
}
