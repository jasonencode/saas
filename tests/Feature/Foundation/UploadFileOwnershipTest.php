<?php

namespace Tests\Feature\Foundation;

use App\Enums\Foundation\FileVisibility;
use App\Enums\User\RealnameType;
use App\Http\Requests\User\StoreUserRealnameRequest;
use App\Models\Foundation\UploadFile;
use App\Models\User\User;
use App\Rules\UploadFileExistsRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class UploadFileOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymous_validation_cannot_reference_an_uploaded_file(): void
    {
        config(['filesystems.private' => 'local']);
        Storage::fake('local');
        $file = $this->upload(User::factory()->create());

        $validator = Validator::make(['file' => $file->getKey()], [
            'file' => [new UploadFileExistsRule(visibility: FileVisibility::Private)],
        ]);

        $this->assertTrue($validator->fails());
        $this->assertSame(['请先登录后上传文件'], $validator->errors()->get('file'));
    }

    public function test_file_removed_after_validation_returns_422_without_saving_realname(): void
    {
        config(['filesystems.private' => 'local']);
        Storage::fake('local');
        $user = User::factory()->create();
        $file = $this->upload($user);
        $this->actingAs($user);
        $this->app->bind(StoreUserRealnameRequest::class, static fn () => new class extends StoreUserRealnameRequest {
            protected function passedValidation(): void
            {
                UploadFile::whereKey($this->validated('id_card_front'))->delete();
            }
        });

        $this->postJson('/api/user/realname', [
            'type' => RealnameType::Personal->value,
            'name' => '张三',
            'id_card_number' => '110105199001010010',
            'id_card_front' => $file->getKey(),
            'id_card_back' => $file->getKey(),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['id_card_front']);

        $this->assertDatabaseMissing('user_realnames', ['user_id' => $user->getKey()]);
    }

    private function upload(User $user): UploadFile
    {
        Storage::disk('local')->put('identity/front.jpg', 'image');

        return UploadFile::create([
            'user_id' => $user->getKey(),
            'original_name' => 'front.jpg',
            'path' => 'identity/front.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 5,
            'disk' => 'local',
            'uploaded_at' => now(),
        ]);
    }
}
