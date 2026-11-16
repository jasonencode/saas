<?php

namespace Tests\Feature\User;

use App\Enums\User\RealnameType;
use App\Models\User\User;
use App\Models\User\UserRealname;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UpgradeRealnameEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_and_trusted_conversion_preserve_identity_and_current_ciphertext(): void
    {
        config(['custom.aes_key' => 'test-only-upgrade-key']);
        $old = $this->record();
        $current = $this->record();
        $currentPayload = $current->getRawOriginal('id_card_number');
        $legacy = $this->legacy('110105199001010010');
        DB::table('user_realnames')->where('id', $old->id)->update(['id_card_number' => $legacy]);

        $this->artisan('realname:upgrade-encryption')->assertExitCode(0);
        $this->assertSame($legacy, $old->fresh()->getRawOriginal('id_card_number'));
        $this->artisan('realname:upgrade-encryption --write')->assertExitCode(1);
        $this->artisan('realname:upgrade-encryption --write --trusted-source')->assertExitCode(0);
        $this->assertSame('110105199001010010', $old->fresh()->decryptedIdCardNumber());
        $this->assertSame($currentPayload, $current->fresh()->getRawOriginal('id_card_number'));
        $converted = $old->fresh()->getRawOriginal('id_card_number');
        $this->artisan('realname:upgrade-encryption --write --trusted-source')->assertExitCode(0);
        $this->assertSame($converted, $old->fresh()->getRawOriginal('id_card_number'));
    }

    public function test_invalid_legacy_record_rolls_back_the_whole_conversion(): void
    {
        config(['custom.aes_key' => 'test-only-upgrade-key']);
        $valid = $this->record();
        $invalid = $this->record();
        $legacy = $this->legacy('110105199001010010');
        DB::table('user_realnames')->where('id', $valid->id)->update(['id_card_number' => $legacy]);
        DB::table('user_realnames')->where('id', $invalid->id)->update(['id_card_number' => $this->legacy('invalid-id-card')]);
        $this->artisan('realname:upgrade-encryption --write --trusted-source')->assertExitCode(1);
        $this->assertSame($legacy, $valid->fresh()->getRawOriginal('id_card_number'));
    }

    private function record(): UserRealname
    {
        return UserRealname::create(['user_id' => User::factory()->create()->id, 'type' => RealnameType::Personal, 'name' => '测试', 'id_card_number' => '110105199001010010']);
    }

    private function legacy(string $plaintext): string
    {
        $iv = random_bytes(16);

        return base64_encode($iv).'|'.base64_encode(openssl_encrypt($plaintext, 'aes-256-cbc', hash('sha256', config('custom.aes_key'), true), OPENSSL_RAW_DATA, $iv));
    }
}
