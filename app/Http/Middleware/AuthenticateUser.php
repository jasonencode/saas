<?php

namespace App\Http\Middleware;

use App\Models\User\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * 用户个人 API 认证：只接受 User 主体及 API 能力
 */
class AuthenticateUser implements AuthenticatesRequests
{
    /**
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('sanctum')->user();

        if ($user === null) {
            throw new AuthenticationException;
        }

        abort_unless($user instanceof User && $user->tokenCan('API'), 403, '此凭据无权访问用户接口');
        Auth::shouldUse('sanctum');

        return $next($request);
    }
}
