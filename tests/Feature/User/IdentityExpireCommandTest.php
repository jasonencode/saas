<?php

namespace Tests\Feature\User;

use App\Models\System\Tenant;
use App\Models\User\Identity;
use App\Models\User\User;
use App\Services\User\IdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class IdentityExpireCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_expiry_scan_returns_success(): void
    {
        $user = $this->expiredUser();

        $this->artisan('app:user:identity-expire')->assertExitCode(0);

        $this->assertSame(0, $user->identities()->count());
    }

    public function test_failed_scan_returns_failure_and_continues_other_users(): void
    {
        $first = $this->expiredUser();
        $second = $this->expiredUser();

        $service = $this->mock(IdentityService::class);
        $service->shouldReceive('removeExpiredForUser')
            ->once()
            ->withArgs(fn (User $user): bool => $user->is($first))
            ->andThrow(new RuntimeException('模拟清理失败'));
        $service->shouldReceive('removeExpiredForUser')
            ->once()
            ->withArgs(fn (User $user): bool => $user->is($second))
            ->andReturn(1);

        $this->artisan('app:user:identity-expire')->assertExitCode(1);
    }

    private function expiredUser(): User
    {
        $user = User::factory()->create();
        $identity = Identity::create([
            'tenant_id' => Tenant::factory()->create()->getKey(),
            'name' => '会员',
            'status' => true,
            'days' => 1,
        ]);
        $user->identities()->attach($identity, [
            'tenant_id' => $identity->tenant_id,
            'start_at' => now()->subDays(2),
            'end_at' => now()->subDay(),
            'serial' => '1',
        ]);

        return $user;
    }
}
