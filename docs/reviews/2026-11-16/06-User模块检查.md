# User检查报告

> **修复回填说明**：审计日期、原测试基线与代码事实保留修复前快照；当前进度以 ✅/⏳ 明细和最新验证为准。15 项实现与正式回归已完成，按用户要求分批提交；未推送。

- **最终验证**：全量 1506 passed / 2 skipped（4208 assertions），正确隔离 PG 综合 45 passed（210 assertions）；Pint passed。详见[验证证据](13-验证证据.md)。

- **检查日期**：2026-11-16；代码基线 `858a50c8`。
- **检查范围**：注册/登录后初始化、用户资料/安全与令牌、身份/实名、地址、推荐关系与计数、用户 API 及两面板资源。
- **检查方式**：个人接口归属和 FormRequest 字段、推荐关系根节点/子树、实名上传闭环走读；现有用户回归加未绑定根节点观察。
- **测试基线**：本轮 `php artisan test --compact` → **1468 passed / 3 failed / 2 skipped**（4043 assertions，263.60s）。推荐根节点首次绑定失败观察通过；密码日志、实名上传、Tenant token 三个跨域问题分别归 SYS/FND/INF。完整命令、失败点和观察源码见[验证证据](13-验证证据.md)。
- **与上一轮关系**：对照 [2026-11-14 总览](../2026-11-14/00-总览-全模块检查.md)和[旧遗留清单](../../todos/reviews-2026-11-14-遗留问题-2026-11-15.md)。当前发现以本轮具体证据为准，旧完成数量不作为本轮测试结果。
- **变更说明**：已完成本轮修复并分批提交，新增回归覆盖相关行为；未新增依赖、未推送。

| 模块 | P0 | P1 | P2 | P3 | 修复结果 | 一句话结论 |
|---|---:|---:|---:|---:|---|---|
| User | 0/0 | 0/0 | 1/1 | 0/0 | 1/1 | 本轮 1 项已修复并通过相关回归。 |
| **合计** | 1/1 | 7/7 | 7/7 | 0/0 | 15/15 | 已修复 15 条，待修复 0 条。 |

> 单元格为“已修复/发现数”；分子只计已验证修复。本轮发现初版均为 ⏳。P0 严重、P1 高、P2 中、P3 低。跨域同源问题只计归属模块一次。

## 模块分析与已核验路径

| 核验路径 | 当前事实与检查结论 | 现有回归（本轮全量运行） |
|---|---|---|
| 小程序身份 | [app/Http/Controllers/Auth/MiniProgramController.php:65](../../../app/Http/Controllers/Auth/MiniProgramController.php#L65)：可信 account/openid 绑定与租户配置、事务初始化已在当前代码和现有回归中核对。 | [tests/Feature/Auth/MiniProgramLoginTest.php](../../../tests/Feature/Auth/MiniProgramLoginTest.php) |
| 实名私有归属 | [app/Http/Requests/User/StoreUserRealnameRequest.php:31](../../../app/Http/Requests/User/StoreUserRealnameRequest.php#L31)：实名 UUID 必须为私有盘且属于当前用户；二次校验和私有链接相关现有测试执行，但真实上传入口缺口归 FND-11。 | [tests/Feature/User/RealnameApiTest.php](../../../tests/Feature/User/RealnameApiTest.php) |
| 实名租户隔离 | [app/Filament/Tenant/Clusters/User/Resources/UserRealnames/UserRealnameResource.php:1](../../../app/Filament/Tenant/Clusters/User/Resources/UserRealnames/UserRealnameResource.php#L1)：列表/详情显式当前租户范围相关回归执行；历史 CBC 展示兼容问题归 FND-12。 | [tests/Feature/User/UserRealnameTenantScopeTest.php](../../../tests/Feature/User/UserRealnameTenantScopeTest.php) |
| 身份与推荐规则 | [app/Services/User/UserRelationService.php:70](../../../app/Services/User/UserRelationService.php#L70)：所有人可推荐且无限绑定时间的决策保留；不能把 root 记录存在等同已经绑定上级。身份过期命令失败退出码回归纳入全量。 | [tests/Feature/User/IdentityExpireCommandTest.php](../../../tests/Feature/User/IdentityExpireCommandTest.php) |

现有回归通过只证明各用例覆盖的分支；不能替代本轮列出的缺失场景。全量的三条失败统一归 TST-05，PostgreSQL 专组失败归 TST-03。

## 问题明细

### USER-17 尚未绑定的推荐人根节点被误判为已经绑定 [P2] ✅ 已修复

- **位置**：[app/Services/User/UserRelationService.php:72](../../../app/Services/User/UserRelationService.php#L72)、[app/Services/User/UserRelationService.php:111](../../../app/Services/User/UserRelationService.php#L111)、[app/Services/User/UserRelationService.php:126](../../../app/Services/User/UserRelationService.php#L126)、[app/Http/Controllers/User/UserRelationController.php:51](../../../app/Http/Controllers/User/UserRelationController.php#L51)。
- **代码事实**：用户首次被别人选为推荐人时 ensureRelation() 创建 parent_id=null 根记录；createRelation() 只要记录 exists 就拒绝，未区分根记录和已经绑定上级的记录。初始化全量根记录也会触发该限制。
- **触发与复现**：child 先绑定 parent，parent 的 parent_id 仍为 null；parent 随后首次绑定 grandparent，得到“用户关系已存在”。
- **影响**：所有用户可推荐、不限制绑定时间的已确认规则未完整落地；先成为推荐人的用户失去首次绑定机会。
- **建议**：只对已绑定上级的记录禁止重复绑定；允许未绑定根节点首次绑定，并同步其子树 path、layer 与祖先统计，保留自荐、无效推荐人和环路保护。
- **验证**：两条未绑定推荐人用例先失败；UserRelationServiceTest + UserRelationApiTest → 21 passed，54 assertions；Pint passed。
- **与旧轮关系**：本轮新增实现缺陷；不恢复已退出的 USER-12 资格或时间窗要求。
- **局限**：本轮不建议新增推广员资格或绑定时间窗；尚未运行修复后的子树迁移回归。
- **修复结果**：✅ 2026-11-16。未绑定上级的根节点允许首次绑定，锁内校验重复绑定并复用子树迁移与统计；保留自荐、环路和无效推荐人保护。


## 检查局限与后续验证

未实跑实名第三方核验；不新增已拒绝的推广员资格或绑定时间窗。

建议先完成对应明细的失败用例与实现修复，再运行最小相关测试及 Pint；涉及 PostgreSQL、Redis 或渠道状态的分支使用相应环境验证。当前文件与[综合问题清单](../../todos/reviews-2026-11-16-综合问题清单.md)的条目、状态及计数一致。

