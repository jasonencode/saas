<?php

namespace App\Policies\User;

use App\Contracts\Attributes\PolicyName;
use App\Contracts\Authenticatable;
use App\Contracts\Policy;
use App\Enums\System\PolicyType;
use App\Enums\User\RealnameStatus;
use App\Models\User\UserRealname;
use Illuminate\Foundation\Auth\User;

class UserRealnamePolicy extends Policy
{
    protected string $modelName = '实名认证';

    protected string $groupName = '用户管理';

    /**
     * 审计资料的删除限制同样适用于平台超管
     */
    public function before(User $user, string $ability = ''): ?bool
    {
        if (in_array($ability, ['delete', 'deleteAny', 'forceDelete', 'forceDeleteAny', 'restore', 'restoreAny'], true)) {
            return false;
        }

        return parent::before($user);
    }

    #[PolicyName('列表', type: PolicyType::Page)]
    public function viewAny(Authenticatable $user): bool
    {
        return $user->hasPermission(__CLASS__, __FUNCTION__);
    }

    #[PolicyName('详情', type: PolicyType::Page)]
    public function view(Authenticatable $user): bool
    {
        return $user->hasPermission(__CLASS__, __FUNCTION__);
    }

    #[PolicyName('审核通过', type: PolicyType::Button)]
    public function approveRealname(Authenticatable $user, UserRealname $record): bool
    {
        if ($record->status !== RealnameStatus::Pending) {
            return false;
        }

        return $user->hasPermission(__CLASS__, __FUNCTION__);
    }

    #[PolicyName('拒绝', type: PolicyType::Button)]
    public function rejectRealname(Authenticatable $user, UserRealname $record): bool
    {
        if ($record->status !== RealnameStatus::Pending) {
            return false;
        }

        return $user->hasPermission(__CLASS__, __FUNCTION__);
    }

    /**
     * 实名认证属于审计资料，禁止删除/强删
     */
    #[PolicyName('删除', type: PolicyType::Button)]
    public function delete(Authenticatable $user): bool
    {
        return false;
    }

    #[PolicyName('批量删除', type: PolicyType::Button)]
    public function deleteAny(Authenticatable $user): bool
    {
        return false;
    }

    #[PolicyName('永久删除', type: PolicyType::Button)]
    public function forceDelete(Authenticatable $user): bool
    {
        return false;
    }

    #[PolicyName('批量永久删除', type: PolicyType::Button)]
    public function forceDeleteAny(Authenticatable $user): bool
    {
        return false;
    }

    #[PolicyName('恢复', type: PolicyType::Button)]
    public function restore(Authenticatable $user): bool
    {
        return false;
    }

    #[PolicyName('批量恢复', type: PolicyType::Button)]
    public function restoreAny(Authenticatable $user): bool
    {
        return false;
    }
}
