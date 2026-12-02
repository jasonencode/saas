# 营销模块（Campaign）

> 活动与优惠域：优惠券、抽奖、红包、秒杀。

## 模块简介

营销域提供拉新、促活与转化的活动能力。它负责“活动规则与发放”，而实际的订单结算、账户入账和渠道转账分别由商城、财务与基础对接域完成。

- 代码位置：`app/Models/Campaign`、`app/Services/Campaign`、`app/Enums/Campaign`、`app/Policies/Campaign`
- 面板入口：`app/Filament/{Backend,Tenant}/Clusters/Campaign`
- API 前缀：`/campaign`

## 功能简介

### 1. 优惠券
- 优惠券 `Coupon`，类型 `CouponType`：固定金额 `fixed`、百分比 `percent`。
- 有效期策略 `ExpiredType`：领取后生效 `receive`、固定区间 `fixed`。
- 关联模型：用户券 `CouponUser`、订单核销 `CouponOrder`、适用商品 `CouponProduct`。
- `CouponService` 负责折扣计算、订单预览、下单应用、按明细分摊、取消/退款释放与定向发券。
- 支持领取限流与“领取后在租户范围校验并预占库存”。

### 2. 抽奖
- 活动 `Lottery`、奖品 `LotteryPrize`、抽奖记录 `LotteryDraw`、中奖记录 `LotteryPrizeRecord`。
- 抽奖模式 `LotteryDrawMode`：免费、积分。
- 奖品类型 `LotteryPrizeType`：余额、积分、优惠券、红包、实物、谢谢参与。
- 奖品状态 `LotteryPrizeStatus`：待发放、发放中、已发放、已过期、已取消。
- `LotteryService` 负责抽奖、剩余次数计算、奖品履约与取消；积分消耗与奖励入账走财务账户。

### 3. 红包
- 红包活动 `Redpack`、红包码 `RedpackCode`。
- 红包码状态 `RedpackCodeStatus`：有效、发放中、已领取、已发放、失败、禁用。
- `RedpackService` 负责批量生成红包码、领取、导出兑换码压缩包。
- `RedpackTransferService` 负责通过微信支付转账发放、对账与确认，失败可回滚。
- 定时任务处理红包过期与转账对账（见 `routes/console.php`）。

### 4. 秒杀
- 活动 `SeckillActivity`（草稿/发布/关闭）、场次 `SeckillSession`（未开始/进行中/结束/取消）、预占记录 `SeckillRecord`（已预占/已下单/已取消/已退款）。
- 失败原因 `SeckillReserveFailure`：未开始、已结束、已取消、售罄、超限、未就绪。
- **注意**：秒杀的活动与场次模型在营销域，但库存预占、价格解析与秒杀下单的运行时服务在 `app/Services/Mall/Seckill`，二者需配合理解。
- 定时任务同步场次状态并核对 Redis 与数据库库存。

## 与其他模块的联系

| 相关模块 | 关系方向 | 说明 |
|----------|----------|------|
| **Mall 商城** | 双向 | 优惠券通过 `coupon_order` 关联订单、`coupon_product` 关联商品，下单时由 `CouponService` 计算并分摊；秒杀下单调用 `Mall\Seckill` 服务。 |
| **User 用户** | 双向 | 用户领券 `coupon_user`、参与抽奖/领红包；剩余抽奖次数、我的优惠券等用户侧接口读取本域数据。 |
| **Finance 财务** | 依赖 | 抽奖/红包奖励通过 `UserAccountService` 入账（余额/积分）；积分抽奖扣减账户资产。 |
| **Foundation 基础对接** | 依赖 | 微信红包发放依赖 `WechatPaymentService::sendRedpack` 及租户微信支付配置。 |
| **System 系统** | 依赖 | 租户隔离、租户模块开关 `AvailableModule::Campaign`、后台审批与事件日志。 |

### 关键联动流程
1. **下单用券**：`CouponService::previewDiscount` 预览 → `applyToOrder` 应用 → `apportionDiscount` 按明细分摊 → 订单取消/退款时 `releaseFromOrder` / `releaseFromRefundedOrder` 释放。
2. **抽奖发奖**：`LotteryService::draw` 扣次数 → 生成中奖记录 → `fulfillPrize` 按奖品类型调用财务入账或发券/红包。
3. **红包发放**：生成红包码 → 用户领取 → `RedpackTransferService::send` 调微信转账 → `reconcile` 对账确认。

## 代码与入口

| 层 | 位置 |
|----|------|
| 模型 | `app/Models/Campaign` |
| 服务 | `app/Services/Campaign` |
| 枚举 | `app/Enums/Campaign` |
| 策略 | `app/Policies/Campaign` |
| 秒杀运行时 | `app/Services/Mall/Seckill` |
| 后台/租户资源 | `app/Filament/{Backend,Tenant}/Clusters/Campaign/Resources` |

## 延伸阅读

- [优惠券系统](../development/coupon-system.md)、[优惠券状态](../flows/coupon-status.md)
- [秒杀系统](../development/seckill-system.md)
- [抽奖奖品状态](../flows/lottery-prize-status.md)、[红包码状态](../flows/redpack-code-status.md)
- API：[营销接口](../apis/campaign.md)
