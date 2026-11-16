<?php

namespace Tests\Feature\Auth;

use App\Models\System\Tenant;
use App\Models\User\User;
use App\Services\Content\SuggestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 租户签名换令牌：返回可直接消费的 Sanctum 明文令牌
 */
class TenantTokenApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_bearer_cannot_read_same_numbered_users_feedback(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['id' => $tenant->id]);
        $suggest = service(SuggestService::class)->store($user, 'bug', null, 'private feedback');
        $token = $tenant->createToken('Tenant', ['API'])->plainTextToken;

        $this->withToken($token)->getJson('/api/contents/suggests/'.$suggest->id)
            ->assertForbidden()->assertJsonMissing(['content' => 'private feedback']);
    }

    public function test_user_api_bearer_can_read_own_feedback(): void
    {
        $user = User::factory()->create();
        $suggest = service(SuggestService::class)->store($user, 'bug', null, 'own feedback');
        $token = $user->createToken('User', ['API'])->plainTextToken;

        $this->withToken($token)->getJson('/api/contents/suggests/'.$suggest->id)
            ->assertOk()->assertJsonPath('messages.list.0.content', 'own feedback');
    }

    public function test_user_bearer_without_api_ability_is_refused(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Restricted', ['other'])->plainTextToken;

        $this->withToken($token)->getJson('/api/contents/suggests')->assertForbidden();
    }

    public function test_feedback_without_bearer_requires_authentication(): void
    {
        $this->getJson('/api/contents/suggests')->assertUnauthorized();
    }

    public function test_tenant_token_is_a_consumable_sanctum_plain_token(): void
    {
        $tenant = Tenant::factory()->create([
            'app_key' => 'tenant-key',
            'app_secret' => 'tenant-secret',
            'status' => true,
            'expired_at' => now()->addDay(),
        ]);

        $timestamp = time();
        $nonce = 'nonce-'.uniqid();
        $signature = hash_hmac(
            'sha256',
            sprintf('app_key=%s&timestamp=%d&nonce=%s', 'tenant-key', $timestamp, $nonce),
            'tenant-secret',
        );

        $response = $this->postJson('/api/auth/tenant', [
            'app_key' => 'tenant-key',
            'timestamp' => $timestamp,
            'nonce' => $nonce,
            'signature' => $signature,
        ]);

        $response->assertOk();

        $token = (string) $response->json('access_token');

        // Sanctum 明文令牌格式为 `id|hash`，不能是 base64（旧实现直接 base64_encode，无法被 Bearer 消费）
        $this->assertMatchesRegularExpression('/^\d+\|[A-Za-z0-9]+$/', $token);
        $this->assertFalse(base64_decode($token, true));

        $this->assertSame('Bearer', $response->json('token_type'));
        $this->assertSame(7200, $response->json('expires_in'));
        $this->assertSame(1, $tenant->tokens()->count());
    }
}
