<?php

namespace App\Filament\Actions\Setting;

use App\Models\System\ScheduleRunLog;
use Filament\Actions\Action;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;

class CleanScheduleRunLogAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'cleanScheduleRunLog';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('清理到期记录');
        $this->icon(Heroicon::OutlinedTrash);
        $this->color(Color::Red);

        $this->visible(fn (): bool => userCan(self::getDefaultName(), ScheduleRunLog::class));

        $this->requiresConfirmation();
        $this->modalDescription('仅清理超过 90 天保留期的任务日志，保留期内记录不会删除。');

        $this->action(function (): void {
            (new ScheduleRunLog)->pruneAll();

            $this->successNotificationTitle('到期任务日志已清理');
            $this->success();
        });
    }
}
