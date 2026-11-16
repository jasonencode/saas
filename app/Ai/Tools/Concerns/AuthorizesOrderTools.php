<?php

namespace App\Ai\Tools\Concerns;

use App\Enums\System\AdminType;
use App\Models\Mall\Order;
use App\Models\System\Administrator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * 每次工具执行均检查管理员订单权限与租户范围
 */
trait AuthorizesOrderTools
{
    public function __construct(
        protected ?int $tenantId = null,
        protected ?Administrator $user = null,
    ) {}

    protected function authorizeOrders(?Order $order = null): void
    {
        if ($this->user === null) {
            throw new AuthorizationException('缺少当前管理员身份');
        }

        if ($this->user->type === AdminType::Tenant
            && ($this->tenantId === null || !$this->user->tenants()->whereKey($this->tenantId)->exists())) {
            throw new AuthorizationException('无权查询此租户的订单');
        }

        Gate::forUser($this->user)->authorize($order === null ? 'viewAny' : 'view', $order ?? Order::class);
    }
}
