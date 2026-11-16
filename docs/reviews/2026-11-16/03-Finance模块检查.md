# Finance检查报告

> **修复回填说明**：审计日期、原测试基线与代码事实保留修复前快照；当前进度以 ✅/⏳ 明细和最新验证为准。15 项实现与正式回归已完成，按用户要求分批提交；未推送。

- **最终验证**：全量 1506 passed / 2 skipped（4208 assertions），正确隔离 PG 综合 45 passed（210 assertions）；Pint passed。详见[验证证据](13-验证证据.md)。

- **检查日期**：2026-11-16；代码基线 `858a50c8`。
- **检查范围**：支付/回调/退款、钱包/充值/提现、开票申请与开具、结算凭据/计划/任务、财务日志、财务两面板资源。
- **检查方式**：资金状态、租户/用户归属、单号/金额口径、事务边界走读；现有资金安全回归与临时发票写入失败观察。
- **测试基线**：本轮 `php artisan test --compact` → **1468 passed / 3 failed / 2 skipped**（4043 assertions，263.60s）。临时发票关联插入失败观察通过，确认主记录残留；真实 Tenant token 的通用主体问题归 INF-30。完整命令、失败点和观察源码见[验证证据](13-验证证据.md)。
- **与上一轮关系**：对照 [2026-11-14 总览](../2026-11-14/00-总览-全模块检查.md)和[旧遗留清单](../../todos/reviews-2026-11-14-遗留问题-2026-11-15.md)。当前发现以本轮具体证据为准，旧完成数量不作为本轮测试结果。
- **变更说明**：已完成本轮修复并分批提交，新增回归覆盖相关行为；未新增依赖、未推送。

| 模块 | P0 | P1 | P2 | P3 | 修复结果 | 一句话结论 |
|---|---:|---:|---:|---:|---|---|
| Finance | 0/0 | 0/0 | 1/1 | 0/0 | 1/1 | 本轮 1 项已修复并通过相关回归。 |
| **合计** | 1/1 | 7/7 | 7/7 | 0/0 | 15/15 | 已修复 15 条，待修复 0 条。 |

> 单元格为“已修复/发现数”；分子只计已验证修复。本轮发现初版均为 ⏳。P0 严重、P1 高、P2 中、P3 低。跨域同源问题只计归属模块一次。

## 模块分析与已核验路径

| 核验路径 | 当前事实与检查结论 | 现有回归（本轮全量运行） |
|---|---|---|
| 支付入口 | [app/Http/Controllers/Finance/PaymentController.php:46](../../../app/Http/Controllers/Finance/PaymentController.php#L46)：创建支付单对业务主体、用户归属与待支付单进行处理；支付安全与金额相关现有回归本轮执行。 | [tests/Feature/Finance/PaymentSecurityTest.php](../../../tests/Feature/Finance/PaymentSecurityTest.php) |
| 退款回调 | [routes/apis/finance.php:25](../../../routes/apis/finance.php#L25)：支付/退款回调有资源锁与限流，退款可信通知、重复通知与申请来源相关现有测试已运行。 | [tests/Feature/Finance/PaymentRefundNotifyTest.php](../../../tests/Feature/Finance/PaymentRefundNotifyTest.php) |
| 发票开具 | [app/Services/Finance/InvoiceService.php:208](../../../app/Services/Finance/InvoiceService.php#L208)：issue() 使用事务与 Pending 条件抢占；这一通过点不覆盖 createApplication() 的创建+关联。 | [tests/Feature/Finance/InvoiceServiceTest.php](../../../tests/Feature/Finance/InvoiceServiceTest.php) |
| 资金审计 | [app/Services/Finance/WithdrawService.php:1](../../../app/Services/Finance/WithdrawService.php#L1)：提现冻结/扣减与日志保护相关回归、结算失败日志和凭据状态链路已纳入走读；平台钱包不拆分仍遵循用户决策。 | [tests/Feature/Finance/FundsAuditLogTest.php](../../../tests/Feature/Finance/FundsAuditLogTest.php) |

现有回归通过只证明各用例覆盖的分支；不能替代本轮列出的缺失场景。全量的三条失败统一归 TST-05，PostgreSQL 专组失败归 TST-03。

## 问题明细

### FIN-14 发票申请主记录与订单关联未整体提交 [P2] ✅ 已修复

- **位置**：[app/Services/Finance/InvoiceService.php:46](../../../app/Services/Finance/InvoiceService.php#L46)、[app/Services/Finance/InvoiceService.php:59](../../../app/Services/Finance/InvoiceService.php#L59)、[app/Services/Finance/InvoiceService.php:71](../../../app/Services/Finance/InvoiceService.php#L71)、[app/Http/Controllers/User/InvoiceController.php:105](../../../app/Http/Controllers/User/InvoiceController.php#L105)。
- **代码事实**：createApplication() 先创建 Pending 主记录，再 orders()->sync()，再派发事件，整个申请流程没有 DB::transaction。API apply() 也没有外层事务。
- **触发与复现**：为 invoice_application_order 插入设置 SQLite 失败 trigger；提交含订单的申请后捕获 QueryException，invoice_applications 仍有 1 条，而关联表为 0 条。
- **影响**：请求失败仍遗留不完整申请，审核人员看不到对应订单，用户重试可能产生重复申请主记录。
- **建议**：将订单校验、主记录、关联写入置于整体事务内，明确事件在事务内还是提交后派发，并验证失败时没有申请残留。
- **验证**：先运行失败回归；CartStockTest + InvoiceServiceTest + InvoiceApiTest + ProductDiscountTest + CartServiceTest → 45 passed，129 assertions；Pint passed。
- **与旧轮关系**：复用 FIN-14：2026-11-01 原条目已包含 create + sync 非原子。11-14 报告缩窄为重复开票，旧待办标已完成；本轮发现原事务子项仍存在。
- **局限**：确认的是 API 的申请链路；Filament 面板的全局事务设置不能替代 API Service 的事务。
- **修复结果**：✅ 2026-11-16。发票申请的订单校验、主记录和关联写入共用事务，关联失败不残留申请或通知。


## 检查局限与后续验证

未对接真实微信/支付宝到账、商户对账或生产结算；活动红包相关三条问题归 Campaign，不重复计财务分母。

建议先完成对应明细的失败用例与实现修复，再运行最小相关测试及 Pint；涉及 PostgreSQL、Redis 或渠道状态的分支使用相应环境验证。当前文件与[综合问题清单](../../todos/reviews-2026-11-16-综合问题清单.md)的条目、状态及计数一致。

