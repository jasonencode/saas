<?php

use Illuminate\Support\Facades\Schedule;

// 删除过期的队列批次
Schedule::command('queue:prune-batches')
    ->daily()
    ->onOneServer();
// 每日自动修剪 Sanctum 过期的令牌
Schedule::command('sanctum:prune-expired --hours=24')
    ->daily()
    ->onOneServer();
// 每日自动修剪模型数据
Schedule::command('model:prune')
    ->weekly()
    ->onOneServer();

// 商城订单自动完成扫描
Schedule::command('app:mall:order-auto-complete')
    ->daily()
    ->onOneServer();

// 秒杀场次状态同步与预热
Schedule::command('seckill:sync-status')
    ->everyMinute()
    ->onOneServer();

// 秒杀名额对账（Redis vs 数据库）
Schedule::command('seckill:reconcile')
    ->everyFiveMinutes()
    ->onOneServer();

// 红包过期：禁用已结束活动的待领取码
Schedule::command('redpack:expire')
    ->daily()
    ->onOneServer();

Schedule::command('redpack:reconcile-transfers')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// 抽奖奖品过期：标记已结束活动的待兑奖记录
Schedule::command('lottery:expire')
    ->daily()
    ->onOneServer();

// 商城订单超时自动签收扫描
Schedule::command('app:mall:order-auto-sign')
    ->hourly()
    ->onOneServer();

// 超时未支付订单自动关闭（延时队列的兜底扫描）
Schedule::command('app:mall:order-auto-close')
    ->everyTenMinutes()
    ->onOneServer();

// 微信退款结果对账（回调丢失时兜底）
Schedule::command('app:finance:reconcile-payment-refunds')
    ->everyFiveMinutes()
    ->onOneServer();

// 关闭超时未支付的支付单/充值单（并尽力关闭微信订单）
Schedule::command('app:finance:expire-payment-orders')
    ->everyTenMinutes()
    ->onOneServer();

// 自提订单超时未核销自动发起退款
Schedule::command('app:mall:pickup-timeout')
    ->daily()
    ->onOneServer();

// 用户身份过期自动清理
Schedule::command('app:user:identity-expire')
    ->daily()
    ->onOneServer();

// 优惠券过期自动清理
Schedule::command('app:campaign:coupon-expire')
    ->daily()
    ->onOneServer();
