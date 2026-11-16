<?php

namespace Tests\Feature\Campaign;

use App\Enums\Campaign\RedpackCodeStatus;
use App\Jobs\Campaign\SendRedpackJob;
use App\Models\Campaign\Redpack;
use App\Models\System\Tenant;
use App\Models\User\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RedpackRecoveryTest extends TestCase
{
    use DatabaseMigrations;

    public function test_reconciliation_recovers_worker_crash_before_transfer_snapshot_was_saved(): void
    {
        Queue::fake();
        $redpack = Redpack::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
        $record = $redpack->codes()->create(['user_id' => User::factory()->create()->id, 'amount' => '8.88', 'status' => RedpackCodeStatus::Sending, 'bill_no' => 'RP-CRASH']);
        DB::table('redpack_codes')->where('id', $record->id)->update(['updated_at' => now()->subMinutes(10)]);

        $this->artisan('redpack:reconcile-transfers')->assertExitCode(0);
        $this->assertSame(RedpackCodeStatus::Claimed, $record->fresh()->status);
        $this->assertSame('RP-CRASH', $record->fresh()->bill_no);
        Queue::assertPushed(SendRedpackJob::class);
    }
}
