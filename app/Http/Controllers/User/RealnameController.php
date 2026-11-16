<?php

namespace App\Http\Controllers\User;

use App\Enums\Foundation\FileVisibility;
use App\Enums\User\RealnameType;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRealnameRequest;
use App\Http\Resources\User\RealnameResource;
use App\Http\Resources\User\RealnameStatusResource;
use App\Http\Responses\ApiResponse;
use App\Models\Foundation\UploadFile;
use App\Models\User\UserRealname;
use App\Services\User\RealnameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class RealnameController extends Controller
{
    public function __construct(
        private readonly RealnameService $realnameService,
    ) {}

    /**
     * 当前用户最新一条实名认证记录
     *
     * 同一认证类型仅保留一条记录；按 id 倒序返回最新一条作为当前状态。
     * 未提交过实名认证时返回空响应。
     *
     * @return JsonResponse 认证记录
     */
    public function index(): JsonResponse
    {
        $realname = UserRealname::where('user_id', Auth::id())
            ->latest('id')
            ->first();

        if (!$realname) {
            return ApiResponse::success(null, '暂未提交实名认证');
        }

        return ApiResponse::success(RealnameResource::make($realname));
    }

    /**
     * 当前用户实名认证状态（轻量，无敏感资料）
     *
     * 以最新一条认证记录为准，返回是否已通过、当前状态等；未提交过认证时相关字段为 null。
     *
     * @return JsonResponse 认证状态
     */
    public function status(): JsonResponse
    {
        $realname = UserRealname::where('user_id', Auth::id())
            ->latest('id')
            ->first();

        return ApiResponse::success(RealnameStatusResource::make($realname));
    }

    /**
     * 提交（或重新提交）实名认证
     *
     * 证件照字段传上传接口返回的文件 UUID，落库前转换为存储路径。
     *
     * @param  StoreUserRealnameRequest  $request  认证请求
     *
     * @return JsonResponse 认证记录
     */
    public function store(StoreUserRealnameRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $type = RealnameType::from($validated['type']);

        $realname = $this->realnameService->submit(
            userId: Auth::id(),
            type: $type,
            data: $this->resolveUploadFilePaths(Arr::except($validated, 'type')),
        );

        return ApiResponse::created(RealnameResource::make($realname->fresh()));
    }

    /**
     * 将证件照的上传文件 UUID 转换为存储路径
     *
     * @param  array<string, mixed>  $data  认证资料
     *
     * @return array<string, mixed> 认证资料（证件照字段已替换为存储路径）
     */
    private function resolveUploadFilePaths(array $data): array
    {
        $fields = ['id_card_front', 'id_card_back', 'business_license'];
        $uuids = array_filter(Arr::only($data, $fields));

        if (empty($uuids)) {
            return $data;
        }

        $files = UploadFile::query()
            ->whereKey(array_values($uuids))
            ->where('user_id', Auth::id())
            ->where('disk', FileVisibility::Private->disk())
            ->get()
            ->keyBy('id');

        foreach (array_keys($uuids) as $field) {
            $file = $files->get($data[$field]);
            if (!$file || !Storage::disk($file->disk)->exists($file->path)) {
                throw ValidationException::withMessages([
                    $field => '文件已失效，请重新上传',
                ]);
            }

            $data[$field] = $file->path;
        }

        return $data;
    }
}
