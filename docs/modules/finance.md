# 财务模块（Finance）

> 资金与票据中枢：支付、退款、账户、充值提现、发票、套餐结算。

## 模块简介

财务域负责所有与“钱和凭据”相关的能力。它不直接面向终端业务，而是以**多态业务单**的方式为商城、充值、权益等场景提供统一的支付与退款能力，并通过账户体系沉淀余额、积分与流水。

- 代码位置：`app/Models/Finance`、`app/Services/Finance`、`app/Enums/Finance`、`app/Policies/Finance`
- 面板入口：`app/Filament/{Backend,Tenant}/Clusters/Finance`
- API 前缀：`/payments`、`/recharge`、`/withdraw`、`/vouchers`；回调路由不带用户鉴权

## 功能简介

### 1. 支付聚合
- 支付单 `PaymentOrder` 通过 `paymentable` 多态关联业务单；`PaymentableResolver` 当前注册 `Mall\Order`（订单）与 `RechargeOrder`（充值）。
- 支付渠道 `PaymentGateway`：微信、支付宝、余额、人工。
- `PaymentService` 提供余额支付、按业务单金额支付、业务标记已支付等能力；`WechatPaymentResolver` / `AlipayResolver` 负责渠道适配。
- 支付状态 `PaymentStatus`：待支付、处理中、已支付、失败、取消、已退款。

### 2. 退款
- 退款单 `PaymentRefund` 通过 `source` 多态关联退款来源（如 `Mall\Refund`），并记录 `creator`、审批人。
- `PaymentRefundService` 覆盖创建、审批、自动审批、执行、完成、重试、失败处理。
- 退款状态 `PaymentRefundStatus`：待处理、已审批、处理中、完成、驳回、取消、失败。
- 定时任务对账微信退款回调丢失的情况。

### 3. 账户与流水
- 用户账户 `UserAccount` 与流水 `UserAccountLog`；资产类型 `AccountAssetType`：余额、积分。
- `UserAccountService` 负责加减资产、冻结/解冻、支付密码校验与设置/修改。
- 账户按用户维度管理，并可关联多个租户（`user_tenant`）。

### 4. 充值与提现
- 充值单 `RechargeOrder`，类型 `RechargeOrderType`：余额、积分；状态覆盖待支付、处理中、已支付、完成、失败、取消。
- `RechargeService` 负责创建、标记支付、完成与失败。
- 提现单 `WithdrawOrder`，渠道 `WithdrawGateway`：微信、支付宝、银行卡；状态覆盖待审核、已审批、处理中、完成、驳回、取消。
- `WithdrawService` 负责手续费计算、创建、审核、完成与取消。

### 5. 发票
- 发票抬头 `InvoiceTitle`（个人/企业）、发票申请 `InvoiceApplication`、发票 `Invoice`、申请与订单关联 `InvoiceApplicationOrder`。
- 申请状态 `InvoiceApplicationStatus`：待处理、通过、驳回；发票状态 `InvoiceStatus`：已开具、已寄出。
- 类型 `InvoiceType`：普通发票、增值税专用发票；`InvoiceService` 负责申请、开具、驳回。
- 发票申请会关联商城订单，申请提交/开具产生领域事件与通知。

### 6. 套餐、任务与结算
- 套餐 `Plan` 通过 `tasks` 配置结算任务；触发方式 `PlanTrigger`：手动、订单完成。
- 结算凭据 `Voucher` 与日志 `VoucherLog`，状态 `VoucherStatus`：待执行、执行中、成功、失败。
- `SettlementService` 以 Pipeline 顺序执行计划下的启用任务，支持并发抢占、失败回滚与重试。
- `TaskService` 解析具体结算任务服务，典型任务是授予用户权益（`User\Identity`）。

## 与其他模块的联系

| 相关模块 | 关系方向 | 说明 |
|----------|----------|------|
| **Mall 商城** | 双向 | 为订单提供支付/退款/发票/结算；`PaymentableResolver` 注册 `Mall\Order`，`PaymentRefund` 的 `source` 指向 `Mall\Refund`；支付、退款回调会回写订单与退款状态。 |
| **Foundation 基础对接** | 依赖 | 微信支付/支付宝的渠道调用分别由 `WechatPaymentService`、`AlipayService` 提供；渠道配置由 Foundation 管理。 |
| **User 用户** | 双向 | 账户 `UserAccount` 属于用户；用户购买权益/续费由 `User\IdentityService` 处理；账户流水类型枚举在 User 域。 |
| **System 系统** | 依赖 | 租户隔离（`Tenant`）、后台管理员审批、事件日志 `EventLogService`、租户模块开关 `AvailableModule::Finance`。 |
| **Campaign 营销** | 被依赖 | 红包/抽奖/奖励通过 `UserAccountService` 入账；微信红包转账依赖 Foundation 支付能力。 |
| **Content 内容** | 间接 | 发票/退款通知通过通知系统触达用户。 |

### 关键联动流程
1. **支付**：业务方创建 `PaymentOrder` → 渠道下单 → 回调 `handleNotify` → `PaymentService` 标记已支付 → 触发订单 `OrderService::pay()` / 充值完成。
2. **退款**：`PaymentRefundService` 审批 → 调用渠道退款 → 回调/对账 → 回写 `PaymentRefund` 与 `Mall\Refund`。
3. **结算**：订单完成或手动触发 → 生成 `Voucher` → `SettlementService` 执行 `Plan->tasks` → 授予权益/发放资产。
4. **账户变动**：所有余额/积分变动统一走 `UserAccountService::modifyAsset`，并写入 `UserAccountLog`。

## 代码与入口

| 层 | 位置 |
|----|------|
| 模型 | `app/Models/Finance` |
| 服务 | `app/Services/Finance` |
| 枚举 | `app/Enums/Finance` |
| 策略 | `app/Policies/Finance` |
| 事件/通知 | `app/Events/Finance`、`app/Notifications/Finance` |
| 后台/租户资源 | `app/Filament/{Backend,Tenant}/Clusters/Finance/Resources` |

## 延伸阅读

- [支付状态流转](../flows/payment-status.md)、[支付退款状态](../flows/payment-refund-status.md)
- [充值状态](../flows/recharge-status.md)、[提现状态](../flows/withdraw-status.md)、[发票状态](../flows/invoice-status.md)
- [PaymentService API](../development/payment-service-api.md)、[RefundService API](../development/refund-service-api.md)
- [凭据结算日志](../development/schedule-log.md)
