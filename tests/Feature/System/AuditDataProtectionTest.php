<?php

namespace Tests\Feature\System;

use App\Filament\Backend\Clusters\Setting\Resources\ApiLogs\Pages\ManageApiLogs;
use App\Filament\Backend\Clusters\Setting\Resources\ScheduleRunLogs\Pages\ManageScheduleRunLogs;
use App\Filament\Backend\Clusters\User\Resources\Realnames\Pages\ManageRealnames;
use App\Models\Campaign\RedpackCode;
use App\Models\System\Administrator;
use App\Models\System\ApiLog;
use App\Models\System\ScheduleRunLog;
use App\Models\User\UserRealname;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AuditDataProtectionTest extends TestCase
{
    use RefreshDatabase;

    public static function protectedRecords(): array
    {
        return [
            'api log' => [ApiLog::class],
            'schedule log' => [ScheduleRunLog::class],
            'realname' => [UserRealname::class],
            'redpack code' => [RedpackCode::class],
        ];
    }

    #[DataProvider('protectedRecords')]
    public function test_super_admin_cannot_delete_audit_records(string $model): void
    {
        $admin = Administrator::factory()->superAdmin()->create();

        $this->assertFalse(Gate::forUser($admin)->allows('deleteAny', $model));
        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', $model));
    }

    public function test_realname_rejects_model_force_deletion(): void
    {
        $realname = UserRealname::factory()->create();

        try {
            $realname->forceDelete();
            $this->fail('实名认证资料应拒绝永久删除');
        } catch (RuntimeException $exception) {
            $this->assertSame('实名认证资料禁止删除', $exception->getMessage());
        }

        $this->assertDatabaseHas('user_realnames', ['id' => $realname->getKey()]);
    }

    public function test_super_admin_has_no_audit_delete_actions(): void
    {
        Filament::setCurrentPanel('backend');
        $this->actingAs(Administrator::factory()->superAdmin()->create(), 'backend');

        Livewire::test(ManageApiLogs::class)
            ->assertTableBulkActionDoesNotExist('delete');
        Livewire::test(ManageScheduleRunLogs::class)
            ->assertTableActionDoesNotExist('delete')
            ->assertTableBulkActionDoesNotExist('delete');
        Livewire::test(ManageRealnames::class)
            ->assertTableBulkActionDoesNotExist('delete')
            ->assertTableBulkActionDoesNotExist('forceDelete')
            ->assertTableBulkActionDoesNotExist('restore');
    }

    public function test_manual_log_cleanup_preserves_records_within_retention(): void
    {
        Filament::setCurrentPanel('backend');
        $this->actingAs(Administrator::factory()->superAdmin()->create(), 'backend');
        $this->freezeTime();
        $old = ScheduleRunLog::factory()->create(['created_at' => now()->subDays(91)]);
        $recent = ScheduleRunLog::factory()->create();

        Livewire::test(ManageScheduleRunLogs::class)->callAction('cleanScheduleRunLog');

        $this->assertDatabaseMissing('schedule_run_logs', ['id' => $old->getKey()]);
        $this->assertDatabaseHas('schedule_run_logs', ['id' => $recent->getKey()]);
    }
}
