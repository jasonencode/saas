# Foundation检查报告

> **修复回填说明**：审计日期、原测试基线与代码事实保留修复前快照；当前进度以 ✅/⏳ 明细和最新验证为准。15 项实现与正式回归已完成，按用户要求分批提交；未推送。

- **最终验证**：全量 1506 passed / 2 skipped（4208 assertions），正确隔离 PG 综合 45 passed（210 assertions）；Pint passed。详见[验证证据](13-验证证据.md)。

- **检查日期**：2026-11-16；代码基线 `858a50c8`。
- **检查范围**：Upload/UploadFile/私有签名、Socialite 与微信/支付宝配置、支付 SDK 适配、AES/RSA、短信及公共辅助能力。
- **检查方式**：上传 UUID→实名闭环、磁盘配置与归属、AES 新旧格式、配置空白编辑与 SDK 参数走读；相关现有测试与分盘/旧密文观察。
- **测试基线**：本轮 `php artisan test --compact` → **1468 passed / 3 failed / 2 skipped**（4043 assertions，263.60s）。分离磁盘实名闭环观察与合成旧 CBC 密文观察均通过；活动转账状态问题归 Campaign。完整命令、失败点和观察源码见[验证证据](13-验证证据.md)。
- **与上一轮关系**：对照 [2026-11-14 总览](../2026-11-14/00-总览-全模块检查.md)和[旧遗留清单](../../todos/reviews-2026-11-14-遗留问题-2026-11-15.md)。当前发现以本轮具体证据为准，旧完成数量不作为本轮测试结果。
- **变更说明**：已完成本轮修复并分批提交，新增回归覆盖相关行为；未新增依赖、未推送。

| 模块 | P0 | P1 | P2 | P3 | 修复结果 | 一句话结论 |
|---|---:|---:|---:|---:|---|---|
| Foundation | 0/0 | 1/1 | 1/1 | 0/0 | 2/2 | 本轮 2 项已修复并通过相关回归。 |
| **合计** | 1/1 | 7/7 | 7/7 | 0/0 | 15/15 | 已修复 15 条，待修复 0 条。 |

> 单元格为“已修复/发现数”；分子只计已验证修复。本轮发现初版均为 ⏳。P0 严重、P1 高、P2 中、P3 低。跨域同源问题只计归属模块一次。

## 模块分析与已核验路径

| 核验路径 | 当前事实与检查结论 | 现有回归（本轮全量运行） |
|---|---|---|
| 上传基础校验 | [app/Services/Foundation/UploadService.php:34](../../../app/Services/Foundation/UploadService.php#L34)：服务支持公私盘并记录上传元数据，规则校验归属/磁盘/实体；API 强制公开是闭环缺口。 | [tests/Feature/Foundation/UploadFileOwnershipTest.php](../../../tests/Feature/Foundation/UploadFileOwnershipTest.php) |
| 认证加密 | [app/Support/AES/AES.php:13](../../../app/Support/AES/AES.php#L13)：新写入使用 AES-256-GCM 并校验认证 tag，旧无认证篡改问题的修复有效；存量两段格式另见 FND-12。 | [tests/Feature/User/RealnameServiceTest.php](../../../tests/Feature/User/RealnameServiceTest.php) |
| 私有链接 | [app/Models/User/UserRealname.php:85](../../../app/Models/User/UserRealname.php#L85)：实名照片使用临时私有链接；签名失败契约现有回归执行，未实测真实 OSS 服务。 | [tests/Feature/Foundation/TemporaryFileUrlTest.php](../../../tests/Feature/Foundation/TemporaryFileUrlTest.php) |
| 第三方配置 | [app/Services/Foundation/WechatPaymentService.php:194](../../../app/Services/Foundation/WechatPaymentService.php#L194)：当前 SDK 返回值与调用参数已核对；配置加密/空白编辑与微信服务相关现有回归执行。 | [tests/Feature/Foundation/AlipaySecretEditingTest.php](../../../tests/Feature/Foundation/AlipaySecretEditingTest.php) |

现有回归通过只证明各用例覆盖的分支；不能替代本轮列出的缺失场景。全量的三条失败统一归 TST-05，PostgreSQL 专组失败归 TST-03。

## 问题明细

### FND-11 实名所需私有文件没有对应用户上传 API [P1] ✅ 已修复

- **位置**：[app/Http/Controllers/System/UploadController.php:31](../../../app/Http/Controllers/System/UploadController.php#L31)、[app/Http/Controllers/System/UploadController.php:49](../../../app/Http/Controllers/System/UploadController.php#L49)、[routes/apis/system.php:33](../../../routes/apis/system.php#L33)、[app/Http/Requests/User/StoreUserRealnameRequest.php:31](../../../app/Http/Requests/User/StoreUserRealnameRequest.php#L31)、[config/filesystems.php:27](../../../config/filesystems.php#L27)、[.env.example:65](../../../.env.example#L65)。
- **代码事实**：现有用户 HTTP 上传入口 image/images 均强制 Public，客户端 visibility=private 无效；实名正反面和营业执照规则要求 Private 上传记录。在公开/私有盘分离的默认部署中，二者不能衔接。
- **触发与复现**：Storage fake 分离 public/local，使用登录用户上传图片并提交返回 UUID；元数据 disk=public，实名请求得到 422“文件不存在”。
- **影响**：个人与企业实名无法从现有用户 API 完成上传→提交闭环；为绕过而公开存储证件又会破坏隐私要求。
- **建议**：提供服务器明确指定 Private 的实名上传入口，保留登录归属、大小/MIME 和实体检查；公开通用图片上传继续按用途处理。
- **验证**：新增闭环/匿名测试先因无入口失败；RealnameApiTest + UploadApiTest + UploadFileOwnershipTest + TemporaryUploadDiskTest → 30 passed，98 assertions；Pint passed。
- **与旧轮关系**：本轮新增闭环缺口；旧文件归属与实体校验保持，不将公开盘限制当错误。
- **局限**：本轮测试使用分离磁盘配置；若部署把两种磁盘配置为同一名称可能掩盖问题，但这不能验证文件确实私有。
- **修复结果**：✅ 2026-11-16。新增 auth.user 保护的实名材料上传入口，固定私有磁盘并记录用户归属；沿用图片格式与大小校验，校准上传日志排除路径。

### FND-12 GCM 替换 CBC 后旧实名密文没有转换路径 [P2] ✅ 已修复

- **位置**：[app/Support/AES/AES.php:71](../../../app/Support/AES/AES.php#L71)、[app/Models/User/UserRealname.php:70](../../../app/Models/User/UserRealname.php#L70)、[app/Filament/Backend/Clusters/User/Resources/Realnames/Tables/RealnamesTable.php:32](../../../app/Filament/Backend/Clusters/User/Resources/Realnames/Tables/RealnamesTable.php#L32)、[app/Filament/Tenant/Clusters/User/Resources/UserRealnames/Schemas/UserRealnameInfolist.php:48](../../../app/Filament/Tenant/Clusters/User/Resources/UserRealnames/Schemas/UserRealnameInfolist.php#L48)。
- **代码事实**：提交 13c37800 将两段 CBC 格式改成三段 GCM；当前 decrypt() 对两段直接抛“密文格式错误”。仓库没有旧数据重新加密命令/迁移或可信升级路径，两面板展示均调用解密。
- **触发与复现**：按 13c37800 父提交的 AES-256-CBC + sha256 派生密钥生成两段合法测试密文；确认旧算法能还原，再放入 UserRealname 原始属性，当前 decryptedIdCardNumber() 抛格式异常。
- **影响**：若存量数据库有切换前身份证密文，相关后台列表/详情不能正常读取，影响实名审核；纯新建数据库不触发。
- **建议**：设计一次性、可信、可回滚的旧密文重加密流程，转换前备份并验证原值；长期写入保持 GCM，并明确格式版本。避免重新默认接受未经认证的任意 CBC 输入。
- **验证**：UpgradeRealnameEncryptionTest 先因缺少命令失败；与 RealnameApiTest 合跑 → 18 passed，55 assertions；Pint passed。
- **与旧轮关系**：本轮新增升级兼容问题；旧 FND-02/INF-06 的认证加密修复有效，不重新提出无认证 CBC 作为常规存储方案。
- **局限**：用合成合法旧数据验证，未读取生产身份证数据；生产是否已有旧格式及数量仍需部署方确认。
- **修复结果**：✅ 2026-11-16。新增显式可信存量 CBC→GCM 转换命令，默认只检查；写入需确认可信来源及备份，严格格式/身份证校验，整批事务回滚并保持 GCM 不变及幂等。常规读取仍只接受 GCM；未执行真实存量转换。


## 检查局限与后续验证

未验证真实微信/支付宝、OSS 或短信请求；FND-12 以数据库存在旧格式密文为触发前提，不断言生产已有故障。

建议先完成对应明细的失败用例与实现修复，再运行最小相关测试及 Pint；涉及 PostgreSQL、Redis 或渠道状态的分支使用相应环境验证。当前文件与[综合问题清单](../../todos/reviews-2026-11-16-综合问题清单.md)的条目、状态及计数一致。

