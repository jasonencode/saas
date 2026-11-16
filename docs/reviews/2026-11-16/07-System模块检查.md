# System检查报告

> **修复回填说明**：审计日期、原测试基线与代码事实保留修复前快照；当前进度以 ✅/⏳ 明细和最新验证为准。15 项实现与正式回归已完成，按用户要求分批提交；未推送。

- **最终验证**：全量 1506 passed / 2 skipped（4208 assertions），正确隔离 PG 综合 45 passed（210 assertions）；Pint passed。详见[验证证据](13-验证证据.md)。

- **检查日期**：2026-11-16；代码基线 `858a50c8`。
- **检查范围**：Administrator/Role/Permission、Tenant 与面板准入、审计/API/任务日志及保留策略、管理员初始化与租户基础配置。
- **检查方式**：权限语义、日志写入与脱敏、删除保护、手动/调度命令失败行为走读；现有权限/审计测试与真实请求字段日志观察。
- **测试基线**：本轮 `php artisan test --compact` → **1468 passed / 3 failed / 2 skipped**（4043 assertions，263.60s）。真实改密字段的中间件观察通过，确认 ApiLog.input 留有测试明文；未统计真实历史日志。完整命令、失败点和观察源码见[验证证据](13-验证证据.md)。
- **与上一轮关系**：对照 [2026-11-14 总览](../2026-11-14/00-总览-全模块检查.md)和[旧遗留清单](../../todos/reviews-2026-11-14-遗留问题-2026-11-15.md)。当前发现以本轮具体证据为准，旧完成数量不作为本轮测试结果。
- **变更说明**：已完成本轮修复并分批提交，新增回归覆盖相关行为；未新增依赖、未推送。

| 模块 | P0 | P1 | P2 | P3 | 修复结果 | 一句话结论 |
|---|---:|---:|---:|---:|---|---|
| System | 0/0 | 1/1 | 0/0 | 0/0 | 1/1 | 本轮 1 项已修复并通过相关回归。 |
| **合计** | 1/1 | 7/7 | 7/7 | 0/0 | 15/15 | 已修复 15 条，待修复 0 条。 |

> 单元格为“已修复/发现数”；分子只计已验证修复。本轮发现初版均为 ⏳。P0 严重、P1 高、P2 中、P3 低。跨域同源问题只计归属模块一次。

## 模块分析与已核验路径

| 核验路径 | 当前事实与检查结论 | 现有回归（本轮全量运行） |
|---|---|---|
| 管理员语义 | [app/Models/System/Administrator.php:67](../../../app/Models/System/Administrator.php#L67)：平台管理员判定和面板准入按当前类型/关联处理，租户 is_sys 角色不应再被等同平台超级管理员。 | [tests/Feature/System/AdministratorTest.php](../../../tests/Feature/System/AdministratorTest.php) |
| 审计删除保护 | [app/Policies/System/ApiLogPolicy.php:21](../../../app/Policies/System/ApiLogPolicy.php#L21)：before() 对 delete/deleteAny 先拒绝，超管同样受限；日志保留/清理相关现有回归执行。 | [tests/Feature/System/AuditDataProtectionTest.php](../../../tests/Feature/System/AuditDataProtectionTest.php) |
| 日志脱敏 | [app/Http/Middleware/ApiRecord.php:150](../../../app/Http/Middleware/ApiRecord.php#L150)：递归敏感键匹配存在，但真实登录改密/支付确认字段名单缺失；已有泛化脱敏测试不能证明全部实际请求安全。 | [tests/Feature/System/ApiRecordMaskingTest.php](../../../tests/Feature/System/ApiRecordMaskingTest.php) |
| 管理员初始化 | [database/seeders/AdministratorSeeder.php:1](../../../database/seeders/AdministratorSeeder.php#L1)：环境变量初始化流程与工厂相关现有回归本轮执行，不引入静态分析依赖。 | [tests/Feature/System/AdministratorSeederTest.php](../../../tests/Feature/System/AdministratorSeederTest.php) |

现有回归通过只证明各用例覆盖的分支；不能替代本轮列出的缺失场景。全量的三条失败统一归 TST-05，PostgreSQL 专组失败归 TST-03。

## 问题明细

### SYS-14 API 审计日志遗漏真实改密字段而记录明文密码 [P1] ✅ 已修复

- **位置**：[app/Http/Middleware/ApiRecord.php:20](../../../app/Http/Middleware/ApiRecord.php#L20)、[app/Http/Middleware/ApiRecord.php:150](../../../app/Http/Middleware/ApiRecord.php#L150)、[app/Http/Requests/User/UpdatePasswordRequest.php:18](../../../app/Http/Requests/User/UpdatePasswordRequest.php#L18)、[app/Http/Requests/User/SetPaymentPasswordRequest.php:19](../../../app/Http/Requests/User/SetPaymentPasswordRequest.php#L19)、[bootstrap/app.php:51](../../../bootstrap/app.php#L51)。
- **代码事实**：SENSITIVE_KEYS 包含 password/old_password，却不包含登录改密的 old_pass/new_pass/re_pass 和支付密码确认字段 re_password。中间件递归匹配名单后序列化请求，遗漏字段原样写入 ApiLog.input。
- **触发与复现**：构造真实改密字段的 PUT /api/user/safe/password Request，通过 ApiRecord；ApiLog.input 保留测试旧/新登录密码及确认支付密码明文。
- **影响**：拥有日志读取权限者或日志备份可取得用户密码；失败请求也可能把敏感输入落库。
- **建议**：按各 FormRequest 的实际字段补齐递归脱敏，覆盖确认字段与失败响应；评估既有日志中这些字段的清理范围，避免把原秘密写入修复日志。
- **验证**：ApiRecordMaskingTest 新用例先复现明文；修复后与 TenantTokenApiTest、SuggestTest 合跑 33 passed，117 assertions；Pint passed。
- **与旧轮关系**：本轮新增；日志已挂载，但脱敏名单未覆盖实际请求字段。
- **局限**：用实际中间件观察请求序列化，没有读取真实用户密码，也未统计生产历史日志泄露量。
- **修复结果**：✅ 2026-11-16。递归脱敏名单加入 old_pass/new_pass/re_pass/re_password；真实改密字段及嵌套确认支付密码在失败响应中也被遮蔽。未读取或清理生产历史日志。


## 检查局限与后续验证

未验证生产日志导出/备份与权限组合的完整矩阵；AI 查询绕过业务策略独立归 AI-01。

建议先完成对应明细的失败用例与实现修复，再运行最小相关测试及 Pint；涉及 PostgreSQL、Redis 或渠道状态的分支使用相应环境验证。当前文件与[综合问题清单](../../todos/reviews-2026-11-16-综合问题清单.md)的条目、状态及计数一致。

