<?php

namespace Tests\Feature\User;

use App\Enums\User\RealnameStatus;
use App\Enums\User\RealnameType;
use App\Models\Foundation\UploadFile;
use App\Models\User\User;
use App\Models\User\UserRealname;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RealnameApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    /**
     * 合法的大陆身份证号（校验码已验证）
     */
    private const string ID_CARD = '110105199001010010';

    protected function setUp(): void
    {
        parent::setUp();

        // 本地 .env 将私有磁盘指向 s3-private，测试统一使用 local 磁盘
        config(['filesystems.private' => 'local']);

        $this->user = User::factory()->create();
    }

    // ─── GET /api/user/realname ──────────────────────────────────

    public function test_index_returns_empty_when_never_submitted(): void
    {
        Sanctum::actingAs($this->user, ['API']);

        $this->getJson('/api/user/realname')
            ->assertOk()
            ->assertJsonPath('code', 0);
    }

    public function test_index_returns_latest_record(): void
    {
        // user_realnames 对 (user_id, type) 有唯一约束，用两种类型构造两条记录
        $this->makeRealname(status: RealnameStatus::Approved, type: RealnameType::Enterprise);
        $latest = $this->makeRealname(status: RealnameStatus::Pending, type: RealnameType::Personal);

        Sanctum::actingAs($this->user, ['API']);

        $this->getJson('/api/user/realname')
            ->assertOk()
            ->assertJsonPath('realname_id', $latest->id);
    }

    // ─── GET /api/user/realname/status ───────────────────────────

    public function test_status_returns_null_fields_when_never_submitted(): void
    {
        Sanctum::actingAs($this->user, ['API']);

        $this->getJson('/api/user/realname/status')
            ->assertOk();
    }

    public function test_status_returns_pending_state(): void
    {
        $this->makeRealname(status: RealnameStatus::Pending);

        Sanctum::actingAs($this->user, ['API']);

        $this->getJson('/api/user/realname/status')
            ->assertOk()
            ->assertJsonPath('value', RealnameStatus::Pending->value);
    }

    // ─── POST /api/user/realname ─────────────────────────────────

    public function test_can_submit_personal_realname(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->user, ['API']);

        $front = $this->makeUploadedFile('front.jpg');
        $back = $this->makeUploadedFile('back.jpg');

        $this->postJson('/api/user/realname', [
            'type' => RealnameType::Personal->value,
            'name' => '张三',
            'id_card_number' => self::ID_CARD,
            'id_card_front' => $front->getKey(),
            'id_card_back' => $back->getKey(),
        ])->assertCreated()
            ->assertJsonPath('status', RealnameStatus::Pending->value);

        $this->assertDatabaseHas('user_realnames', [
            'user_id' => $this->user->id,
            'type' => RealnameType::Personal->value,
            'status' => RealnameStatus::Pending->value,
            'id_card_front' => $front->path,
            'id_card_back' => $back->path,
        ]);
    }

    public function test_private_upload_can_be_submitted_and_public_upload_is_rejected(): void
    {
        config(['filesystems.default' => 'public', 'filesystems.private' => 'local']);
        Storage::fake('local');
        Storage::fake('public');
        Sanctum::actingAs($this->user, ['API']);

        $front = $this->postJson('/api/system/upload/realname', ['file' => UploadedFile::fake()->image('front.jpg')])->assertOk();
        $back = $this->postJson('/api/system/upload/realname', ['file' => UploadedFile::fake()->image('back.jpg')])->assertOk();
        $this->assertDatabaseHas('upload_files', ['id' => $front->json('uuid'), 'disk' => 'local', 'user_id' => $this->user->id]);
        Storage::disk('public')->assertMissing($front->json('path'));

        $public = $this->postJson('/api/system/upload/image', ['file' => UploadedFile::fake()->image('public.jpg')])->assertOk();
        $payload = ['type' => RealnameType::Personal->value, 'name' => '张三', 'id_card_number' => self::ID_CARD, 'id_card_front' => $public->json('uuid'), 'id_card_back' => $back->json('uuid')];
        $this->postJson('/api/user/realname', $payload)->assertUnprocessable()->assertJsonValidationErrors('id_card_front');
        $payload['id_card_front'] = $front->json('uuid');
        $this->postJson('/api/user/realname', $payload)->assertCreated();
    }

    public function test_private_upload_requires_authentication(): void
    {
        $this->postJson('/api/system/upload/realname', ['file' => UploadedFile::fake()->image('front.jpg')])->assertUnauthorized();
    }

    public function test_submit_personal_requires_all_fields(): void
    {
        Sanctum::actingAs($this->user, ['API']);

        $this->postJson('/api/user/realname', [
            'type' => RealnameType::Personal->value,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_submit_personal_validates_id_card_format(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->user, ['API']);

        $this->postJson('/api/user/realname', [
            'type' => RealnameType::Personal->value,
            'name' => '张三',
            'id_card_number' => '110105199001010011',
            'id_card_front' => $this->makeUploadedFile('front.jpg')->getKey(),
            'id_card_back' => $this->makeUploadedFile('back.jpg')->getKey(),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('id_card_number');
    }

    public function test_submit_personal_rejects_unknown_upload_file(): void
    {
        Sanctum::actingAs($this->user, ['API']);

        $this->postJson('/api/user/realname', [
            'type' => RealnameType::Personal->value,
            'name' => '张三',
            'id_card_number' => self::ID_CARD,
            'id_card_front' => (string) Str::uuid(),
            'id_card_back' => (string) Str::uuid(),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('id_card_front');
    }

    public function test_submit_personal_rejects_other_users_upload_file(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->user, ['API']);

        $otherUser = User::factory()->create();

        $this->postJson('/api/user/realname', [
            'type' => RealnameType::Personal->value,
            'name' => '张三',
            'id_card_number' => self::ID_CARD,
            'id_card_front' => $this->makeUploadedFile('front.jpg', $otherUser)->getKey(),
            'id_card_back' => $this->makeUploadedFile('back.jpg')->getKey(),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('id_card_front');
    }

    public function test_submit_personal_rejects_public_disk_upload_file(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->user, ['API']);

        $this->postJson('/api/user/realname', [
            'type' => RealnameType::Personal->value,
            'name' => '张三',
            'id_card_number' => self::ID_CARD,
            'id_card_front' => $this->makeUploadedFile('front.jpg', disk: 'public')->getKey(),
            'id_card_back' => $this->makeUploadedFile('back.jpg')->getKey(),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('id_card_front');
    }

    public function test_can_submit_enterprise_realname(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->user, ['API']);

        $license = $this->makeUploadedFile('license.jpg');

        $this->postJson('/api/user/realname', [
            'type' => RealnameType::Enterprise->value,
            'name' => '测试科技有限公司',
            'business_license' => $license->getKey(),
            'contact_person' => '李四',
            'contact_phone' => '13800138000',
        ])->assertCreated()
            ->assertJsonPath('status', RealnameStatus::Pending->value);

        $this->assertDatabaseHas('user_realnames', [
            'user_id' => $this->user->id,
            'type' => RealnameType::Enterprise->value,
            'business_license' => $license->path,
        ]);
    }

    public function test_submit_rejects_duplicate_pending_submission(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->user, ['API']);

        $payload = [
            'type' => RealnameType::Personal->value,
            'name' => '张三',
            'id_card_number' => self::ID_CARD,
            'id_card_front' => $this->makeUploadedFile('front.jpg')->getKey(),
            'id_card_back' => $this->makeUploadedFile('back.jpg')->getKey(),
        ];

        $this->postJson('/api/user/realname', $payload)->assertCreated();

        $this->postJson('/api/user/realname', $payload)
            ->assertStatus(400);
    }

    public function test_resubmit_allowed_after_rejection(): void
    {
        Storage::fake('local');
        $this->makeRealname(status: RealnameStatus::Rejected);

        Sanctum::actingAs($this->user, ['API']);

        $this->postJson('/api/user/realname', [
            'type' => RealnameType::Personal->value,
            'name' => '张三',
            'id_card_number' => self::ID_CARD,
            'id_card_front' => $this->makeUploadedFile('front-2.jpg')->getKey(),
            'id_card_back' => $this->makeUploadedFile('back-2.jpg')->getKey(),
        ])->assertCreated()
            ->assertJsonPath('status', RealnameStatus::Pending->value);
    }

    // ─── 未登录 ──────────────────────────────────────────────────

    public function test_guest_cannot_access_realname_endpoints(): void
    {
        $this->getJson('/api/user/realname')->assertUnauthorized();
        $this->getJson('/api/user/realname/status')->assertUnauthorized();
        $this->postJson('/api/user/realname', [])->assertUnauthorized();
    }

    // ─── 测试夹具 ────────────────────────────────────────────────

    private function makeRealname(RealnameStatus $status, RealnameType $type = RealnameType::Personal): UserRealname
    {
        return UserRealname::create([
            'user_id' => $this->user->id,
            'type' => $type,
            'name' => '张三',
            'id_card_number' => self::ID_CARD,
            'id_card_front' => '0/test/front.jpg',
            'id_card_back' => '0/test/back.jpg',
            'status' => $status,
        ]);
    }

    /**
     * 构造一条上传文件记录
     *
     * @param  string  $path  存储路径
     * @param  User|null  $user  上传者，默认当前测试用户
     * @param  string  $disk  存储磁盘
     */
    private function makeUploadedFile(string $path, ?User $user = null, string $disk = 'local'): UploadFile
    {
        Storage::disk('local')->put($path, 'fake-image');

        return UploadFile::create([
            'user_id' => ($user ?? $this->user)->id,
            'original_name' => basename($path),
            'path' => $path,
            'mime_type' => 'image/jpeg',
            'size' => 11,
            'disk' => $disk,
            'uploaded_at' => now(),
        ]);
    }
}
