<?php

namespace App\Console\Commands\Campaign;

use App\Enums\Campaign\LotteryPrizeStatus;
use App\Enums\Campaign\RedpackCodeStatus;
use App\Models\Campaign\LotteryPrizeRecord;
use App\Models\Campaign\RedpackCode;
use App\Services\Campaign\RedpackTransferService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

#[Signature('redpack:reconcile-transfers')]
#[Description('查询发送中的红包转账并收尾，恢复超时任务')]
class ReconcileRedpackTransfersCommand extends Command
{
    public function handle(RedpackTransferService $service): int
    {
        $failed = 0;

        foreach ([RedpackCode::class => RedpackCodeStatus::Sending, LotteryPrizeRecord::class => LotteryPrizeStatus::Sending] as $model => $status) {
            $model::query()->where('status', $status)->where('updated_at', '<=', now()->subMinutes(5))
                ->chunkById(100, function (Collection $records) use ($service, &$failed): void {
                    foreach ($records as $record) {
                        try {
                            $service->reconcile($record);
                        } catch (Throwable $exception) {
                            $failed++;
                            report($exception);
                        }
                    }
                });
        }

        $this->info(sprintf('转账对账完成，失败 %d 条。', $failed));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
