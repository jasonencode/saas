<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\User\UserProfileResource;
use App\Http\Responses\ApiResponse;
use App\Models\User\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RegisterController extends Controller
{
    /**
     * 用户注册
     *
     * @param  RegisterRequest  $request  注册请求
     *
     * @return JsonResponse 注册结果
     */
    public function index(RegisterRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request): User {
            $user = User::create([
                'username' => $request->safe()->string('username'),
                'password' => $request->safe()->string('password'),
            ]);

            // User::created 的 profile/account 初始化失败会被静默记录；
            // 注册链路必须整体回滚，避免留下「有用户无账户」的半初始化账号
            if (!$user->account()->exists() || !$user->profile()->exists()) {
                throw new RuntimeException('用户初始化失败，请稍后重试');
            }

            return $user;
        });

        return ApiResponse::created(UserProfileResource::make($user), '用户注册成功');
    }
}
