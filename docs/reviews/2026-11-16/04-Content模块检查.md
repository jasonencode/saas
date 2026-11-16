# Content检查报告

> **修复回填说明**：审计日期、原测试基线与代码事实保留修复前快照；当前进度以 ✅/⏳ 明细和最新验证为准。15 项实现与正式回归已完成，按用户要求分批提交；未推送。

- **最终验证**：全量 1506 passed / 2 skipped（4208 assertions），正确隔离 PG 综合 45 passed（210 assertions）；Pint passed。详见[验证证据](13-验证证据.md)。

- **检查日期**：2026-11-16；代码基线 `858a50c8`。
- **检查范围**：内容、评论、分类树、单页、标签、建议反馈/消息、AppVersion；内容 API 与租户面板资源。
- **检查方式**：公开列表/详情的租户约束、评论写入、分类树、反馈归属及版本查询走读；相关现有测试全量运行。
- **测试基线**：本轮 `php artisan test --compact` → **1468 passed / 3 failed / 2 skipped**（4043 assertions，263.60s）。反馈跨主体读取已实跑复现，统一由基础设施报告计数；本轮 Content 现有测试未出现全量失败项。完整命令、失败点和观察源码见[验证证据](13-验证证据.md)。
- **与上一轮关系**：对照 [2026-11-14 总览](../2026-11-14/00-总览-全模块检查.md)和[旧遗留清单](../../todos/reviews-2026-11-14-遗留问题-2026-11-15.md)。当前发现以本轮具体证据为准，旧完成数量不作为本轮测试结果。
- **变更说明**：已完成本轮修复并分批提交，新增回归覆盖相关行为；未新增依赖、未推送。

| 模块 | P0 | P1 | P2 | P3 | 修复结果 | 一句话结论 |
|---|---:|---:|---:|---:|---|---|
| Content | 0/0 | 0/0 | 0/0 | 0/0 | 0/0 | 本轮未新增 Content 独立编号；反馈主体越权归 INF-30。 |
| **合计** | 1/1 | 7/7 | 7/7 | 0/0 | 15/15 | 已修复 15 条，待修复 0 条。 |

> 单元格为“已修复/发现数”；分子只计已验证修复。本轮发现初版均为 ⏳。P0 严重、P1 高、P2 中、P3 低。跨域同源问题只计归属模块一次。

## 模块分析与已核验路径

| 核验路径 | 当前事实与检查结论 | 现有回归（本轮全量运行） |
|---|---|---|
| 内容查询 | [app/Http/Controllers/Content/ContentController.php:28](../../../app/Http/Controllers/Content/ContentController.php#L28)：检查列表与详情按当前租户解析的边界，现有匿名/租户与详情相关回归执行。 | [tests/Feature/Content/ContentApiTest.php](../../../tests/Feature/Content/ContentApiTest.php) |
| 评论写入 | [app/Http/Controllers/Content/CommentController.php:54](../../../app/Http/Controllers/Content/CommentController.php#L54)：评论接口有登录、锁与限流，内容归属校验方法参与写入；评论租户面板约束纳入现有回归。 | [tests/Feature/Content/CommentApiTest.php](../../../tests/Feature/Content/CommentApiTest.php) |
| 分类与单页 | [app/Http/Controllers/Content/SinglePageController.php:47](../../../app/Http/Controllers/Content/SinglePageController.php#L47)：分类树及 slug 查询走读，跨租户/公开列表相关现有回归执行。 | [tests/Feature/Content/SinglePageAndTagApiTest.php](../../../tests/Feature/Content/SinglePageAndTagApiTest.php) |
| 建议反馈 | [app/Http/Controllers/Content/SuggestController.php:72](../../../app/Http/Controllers/Content/SuggestController.php#L72)：普通 User 归属有数字校验，但真实 Tenant token 可读同号用户反馈；详见 INF-30。 | [tests/Feature/Content/SuggestTest.php](../../../tests/Feature/Content/SuggestTest.php) |
| 版本查询 | [app/Services/Content/AppVersionService.php:1](../../../app/Services/Content/AppVersionService.php#L1)：版本服务现有回归运行；不将服务测试等同于 PostgreSQL 控制器 split_part 全路径验证。 | [tests/Feature/Content/AppVersionServiceTest.php](../../../tests/Feature/Content/AppVersionServiceTest.php) |

现有回归通过只证明各用例覆盖的分支；不能替代本轮列出的缺失场景。全量的三条失败统一归 TST-05，PostgreSQL 专组失败归 TST-03。

## 问题明细

本轮没有登记本模块的独立待修复编号。上表中的跨域风险按原归属计数；不能将 0/0 解读为全部行为已被穷尽验证。

## 检查局限与后续验证

0/0 表示本轮没有独立登记问题，不表示所有内容行为绝无缺陷；AppVersion 的 PostgreSQL 控制器路径没有专项 HTTP 实跑。

建议先完成对应明细的失败用例与实现修复，再运行最小相关测试及 Pint；涉及 PostgreSQL、Redis 或渠道状态的分支使用相应环境验证。当前文件与[综合问题清单](../../todos/reviews-2026-11-16-综合问题清单.md)的条目、状态及计数一致。

