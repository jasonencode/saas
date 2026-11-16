# BlockChain 范围核查检查报告

> **修复回填说明**：审计日期、原测试基线与代码事实保留修复前快照；当前进度以 ✅/⏳ 明细和最新验证为准。15 项实现与正式回归已完成，按用户要求分批提交；未推送。

- **最终验证**：全量 1506 passed / 2 skipped（4208 assertions），正确隔离 PG 综合 45 passed（210 assertions）；Pint passed。详见[验证证据](13-验证证据.md)。

- **检查日期**：2026-11-16；代码基线 `858a50c8`。
- **检查范围**：app、routes、database/migrations、config 中正式 BlockChain 代码；租户可用模块枚举。
- **检查方式**：文件目录枚举与关键词检索：rg -n -i "blockchain|block.chain|区块链" app routes database/migrations config；对照 AvailableModule。
- **测试基线**：本轮 `php artisan test --compact` → **1468 passed / 3 failed / 2 skipped**（4043 assertions，263.60s）。没有正式 BlockChain 测试目标，不虚构运行结果；枚举相关现有测试纳入全量基线。完整命令、失败点和观察源码见[验证证据](13-验证证据.md)。
- **与上一轮关系**：对照 [2026-11-14 总览](../2026-11-14/00-总览-全模块检查.md)和[旧遗留清单](../../todos/reviews-2026-11-14-遗留问题-2026-11-15.md)。当前发现以本轮具体证据为准，旧完成数量不作为本轮测试结果。
- **变更说明**：已完成本轮修复并分批提交，新增回归覆盖相关行为；未新增依赖、未推送。

| 模块 | P0 | P1 | P2 | P3 | 修复结果 | 一句话结论 |
|---|---:|---:|---:|---:|---|---|
| BlockChain 范围核查 | 0/0 | 0/0 | 0/0 | 0/0 | 0/0 | 当前正式代码中未发现 BlockChain 实现，本轮标为不适用。 |
| **合计** | 1/1 | 7/7 | 7/7 | 0/0 | 15/15 | 已修复 15 条，待修复 0 条。 |

> 单元格为“已修复/发现数”；分子只计已验证修复。本轮发现初版均为 ⏳。P0 严重、P1 高、P2 中、P3 低。跨域同源问题只计归属模块一次。

## 模块分析与已核验路径

| 核验路径 | 当前事实与检查结论 | 现有回归（本轮全量运行） |
|---|---|---|
| 模块声明 | [app/Enums/System/AvailableModule.php:16](../../../app/Enums/System/AvailableModule.php#L16)：AvailableModule 仅包含 Mall/Content/Campaign/Finance/User/Foundation，没有 BlockChain 的租户入口。 | [tests/Unit/Enums/System/AvailableModuleTest.php](../../../tests/Unit/Enums/System/AvailableModuleTest.php) |

现有回归通过只证明各用例覆盖的分支；不能替代本轮列出的缺失场景。全量的三条失败统一归 TST-05，PostgreSQL 专组失败归 TST-03。

## 问题明细

本轮没有登记本模块的独立待修复编号。上表中的跨域风险按原归属计数；不能将 0/0 解读为全部行为已被穷尽验证。

## 检查局限与后续验证

只检查仓库正式实现；AGENTS 指出的忽略目录 modules 和测试命令不作为可交付实现。若代码在外部仓库，需纳入其独立审计；这不是本轮待修复缺陷。

建议先完成对应明细的失败用例与实现修复，再运行最小相关测试及 Pint；涉及 PostgreSQL、Redis 或渠道状态的分支使用相应环境验证。当前文件与[综合问题清单](../../todos/reviews-2026-11-16-综合问题清单.md)的条目、状态及计数一致。

