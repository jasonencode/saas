# Campaign检查报告

> **修复回填说明**：审计日期、原测试基线与代码事实保留修复前快照；当前进度以 ✅/⏳ 明细和最新验证为准。15 项实现与正式回归已完成，按用户要求分批提交；未推送。

- **最终验证**：全量 1506 passed / 2 skipped（4208 assertions），正确隔离 PG 综合 45 passed（210 assertions）；Pint passed。详见[验证证据](13-验证证据.md)。

- **检查日期**：2026-11-16；代码基线 `858a50c8`。
- **检查范围**：优惠券领取/核销/释放、红包领取与发送 Job、抽奖积分/库存/兑奖、秒杀场次/预扣/对账及两面板活动资源。
- **检查方式**：关键权益与资金链路走读；使用 SDK mock 检查任务快照并发、跨租户 openid 及待确认转账状态；秒杀异常由 Mall 编排报告承接。
- **测试基线**：本轮 `php artisan test --compact` → **1468 passed / 3 failed / 2 skipped**（4043 assertions，263.60s）。三条红包观察均通过，证明当前错误行为存在；秒杀观察归 MALL-35。完整命令、失败点和观察源码见[验证证据](13-验证证据.md)。
- **与上一轮关系**：对照 [2026-11-14 总览](../2026-11-14/00-总览-全模块检查.md)和[旧遗留清单](../../todos/reviews-2026-11-14-遗留问题-2026-11-15.md)。当前发现以本轮具体证据为准，旧完成数量不作为本轮测试结果。
- **变更说明**：已完成本轮修复并分批提交，新增回归覆盖相关行为；未新增依赖、未推送。

| 模块 | P0 | P1 | P2 | P3 | 修复结果 | 一句话结论 |
|---|---:|---:|---:|---:|---|---|
| Campaign | 1/1 | 2/2 | 0/0 | 0/0 | 3/3 | 本轮 3 项已修复并通过相关回归。 |
| **合计** | 1/1 | 7/7 | 7/7 | 0/0 | 15/15 | 已修复 15 条，待修复 0 条。 |

> 单元格为“已修复/发现数”；分子只计已验证修复。本轮发现初版均为 ⏳。P0 严重、P1 高、P2 中、P3 低。跨域同源问题只计归属模块一次。

## 模块分析与已核验路径

| 核验路径 | 当前事实与检查结论 | 现有回归（本轮全量运行） |
|---|---|---|
| 优惠券 | [app/Services/Campaign/CouponService.php:1](../../../app/Services/Campaign/CouponService.php#L1)：发放量与核销可用性、订单用券及取消/退款释放相关现有回归执行，旧发满不能用的关键路径已对照。 | [tests/Feature/Mall/CouponRefundTest.php](../../../tests/Feature/Mall/CouponRefundTest.php) |
| 红包商户归属 | [app/Jobs/Campaign/SendRedpackJob.php:137](../../../app/Jobs/Campaign/SendRedpackJob.php#L137)：商户选择已按活动 tenant_id 收窄；这只能证明商户正确，openid 仍需匹配商户应用。 | [tests/Feature/Campaign/RedpackServiceTest.php](../../../tests/Feature/Campaign/RedpackServiceTest.php) |
| 抽奖与兑奖 | [app/Services/Campaign/LotteryService.php:1](../../../app/Services/Campaign/LotteryService.php#L1)：积分扣减、抽奖库存、领取/发奖入口与删除/编辑策略走读，红包奖品共享发送缺口见三条明细。 | [tests/Feature/Campaign/LotteryServiceTest.php](../../../tests/Feature/Campaign/LotteryServiceTest.php) |
| 秒杀 | [app/Services/Mall/Seckill/RedisSeckillStockCounter.php:67](../../../app/Services/Mall/Seckill/RedisSeckillStockCounter.php#L67)：预扣、用户额度、记录与回补路径核对；MALL-35 说明绑定失败会释放名额而订单残留。 | [tests/Feature/Mall/SeckillOrderTest.php](../../../tests/Feature/Mall/SeckillOrderTest.php) |

现有回归通过只证明各用例覆盖的分支；不能替代本轮列出的缺失场景。全量的三条失败统一归 TST-05，PostgreSQL 专组失败归 TST-03。

## 问题明细

### CAMP-01 红包任务并发旧快照仍能生成不同单号重复请求打款 [P0] ✅ 已修复

- **位置**：[app/Jobs/Campaign/SendRedpackJob.php:38](../../../app/Jobs/Campaign/SendRedpackJob.php#L38)、[app/Jobs/Campaign/SendRedpackJob.php:78](../../../app/Jobs/Campaign/SendRedpackJob.php#L78)、[app/Jobs/Campaign/SendRedpackJob.php:86](../../../app/Jobs/Campaign/SendRedpackJob.php#L86)、[app/Jobs/Campaign/SendLotteryRedpackJob.php:37](../../../app/Jobs/Campaign/SendLotteryRedpackJob.php#L37)、[app/Jobs/Campaign/SendLotteryRedpackJob.php:93](../../../app/Jobs/Campaign/SendLotteryRedpackJob.php#L93)。
- **代码事实**：状态与 bill_no 判断基于已加载模型；两个任务都读到旧快照时，各自生成单号并普通 update，没有数据库条件抢占或锁内确定单号。Sent 守卫与单实例重试复用不能覆盖这一交错。
- **触发与复现**：同一 Claimed 红包码提前加载两个独立实例，先后执行两个 Job，模拟并发读取同一旧快照；SDK mock 收到两次请求且 billNo 不同。
- **影响**：渠道按商户单号去重无法合并不同单号，存在重复出款风险。保留 P0 是因为同一权益可以发出两笔独立资金请求。
- **建议**：在领取/创建权益或数据库锁内一次性落稳定商户单号，并用数据库条件更新抢占发送权；重试沿用同一单号，渠道结果不明先查单。普通红包与抽奖红包一起收口。
- **验证**：先复现两种 Job 旧快照/发送中重入均重复调用；修复后 php artisan test --compact tests/Feature/Campaign/RedpackDeliveryTest.php tests/Feature/Campaign/RedpackClaimTest.php tests/Feature/Campaign/LotteryRedpackFulfillmentTest.php → 24 passed，67 assertions；Pint passed。
- **与旧轮关系**：复用原红包幂等编号及 P0 级别；旧“已修复”结论未覆盖并发抢占。
- **局限**：普通红包已运行观察用例；抽奖红包为同结构走读证据。未执行多进程压力测试或真实渠道转账，未声称实际已经发生双重到账。
- **修复结果**：✅ 2026-11-16。两个红包 Job 锁内一次性保存稳定商户单号并抢占 Sending，拒绝并发及旧快照；渠道结果不明保留发送中，由 CAMP-20 先查原单再收尾或重试。

### CAMP-19 活动红包选择 openid 时未匹配租户与商户应用 [P1] ✅ 已修复

- **位置**：[app/Jobs/Campaign/SendRedpackJob.php:127](../../../app/Jobs/Campaign/SendRedpackJob.php#L127)、[app/Jobs/Campaign/SendLotteryRedpackJob.php:78](../../../app/Jobs/Campaign/SendLotteryRedpackJob.php#L78)、[app/Jobs/Campaign/SendRedpackJob.php:144](../../../app/Jobs/Campaign/SendRedpackJob.php#L144)。
- **代码事实**：商户已按活动 tenant_id 选择，但两个 Job 的 Socialite 查询只限定账号 provider=WeChat，直接取首个 provider_id，没有匹配活动租户或商户 app_id。
- **触发与复现**：同一用户先绑定租户 A/app A 的 openid，再绑定 B/app B；活动与商户属于 B。执行 B 红包 Job，mock 实际接收到 openid-A。
- **影响**：openid 属于不同应用，转账可能失败；相同 provider_id 在另一应用中的含义也不能作为正确收款身份依据。
- **建议**：先解析活动所属有效商户及其 app_id，再选择匹配 tenant_id、SocialiteAccount 和 app_key 的绑定；查不到明确失败，不回退任意微信绑定。
- **验证**：跨租户/应用绑定两条回归先失败；RedpackDeliveryTest + RedpackClaimTest + LotteryRedpackFulfillmentTest → 26 passed，75 assertions；Pint passed。
- **与旧轮关系**：本轮新增；旧 CAMP-03 已修复商户租户选择，本条是收款身份选择缺口。
- **局限**：普通红包已执行，抽奖红包为相同查询走读；支付/提现 Controller 已有租户与商户应用过滤，不将其已修链路重复列错。
- **修复结果**：✅ 2026-11-16。先确定活动租户商户，再同时匹配绑定与账号租户、WeChat provider、商户 app_id；缺少匹配绑定明确失败且不回退。

### CAMP-20 渠道转账未到成功终态即标记红包已发放 [P1] ✅ 已修复

- **位置**：[app/Jobs/Campaign/SendRedpackJob.php:86](../../../app/Jobs/Campaign/SendRedpackJob.php#L86)、[app/Jobs/Campaign/SendRedpackJob.php:100](../../../app/Jobs/Campaign/SendRedpackJob.php#L100)、[app/Jobs/Campaign/SendLotteryRedpackJob.php:97](../../../app/Jobs/Campaign/SendLotteryRedpackJob.php#L97)、[app/Jobs/Campaign/SendLotteryRedpackJob.php:112](../../../app/Jobs/Campaign/SendLotteryRedpackJob.php#L112)、[app/Services/Foundation/WechatPaymentService.php:226](../../../app/Services/Foundation/WechatPaymentService.php#L226)、[app/Services/Foundation/WechatPaymentService.php:241](../../../app/Services/Foundation/WechatPaymentService.php#L241)。
- **代码事实**：WechatPaymentService 返回 transfer() 的渠道响应 Collection；Job 不读 state，调用未抛异常即置 Sent/Fulfilled。两个 Job 未传转账 notify_url；当前路由只有支付与退款回调，未发现活动转账终态回填入口。
- **触发与复现**：mock sendRedpack 返回 state=WAIT_USER_CONFIRM 与 package_info，执行后红包码立即变为 Sent。
- **影响**：用户尚未确认收款时权益已记成功；后续取消/失败不能正确反映，兑付状态与真实资金状态脱节。
- **建议**：按渠道状态保留 Sending/待确认，仅成功终态记已发放；补可信转账通知或按单号查询收尾，幂等回填终态并保留失败原因。
- **验证**：等待确认和失败/取消回归先失败；Campaign 专项 179 passed，470 assertions；最终相关专项 39 passed，167 assertions；正确隔离 PG 综合 45 passed，210 assertions，合并迁移后 PG 组及红包再跑 12 passed，74 assertions；Pint passed。未真实打款。
- **与旧轮关系**：本轮新增；与 CAMP-01 的发送幂等分开验证、分别修复。
- **局限**：使用 SDK mock，没有真实发款；需按当前已安装渠道 SDK/商户产品核对最终状态集合，不能仅凭 HTTP 成功判到账。
- **修复结果**：✅ 2026-11-16。仅渠道 SUCCESS 标记完成；等待确认/处理中/未知结果保留 Sending，失败或取消记终态。持久化原商户、应用、接收者、金额和确认参数，定时查单校验身份与金额，仅明确查无原单才用原单号重试，并恢复调用前任务崩溃。SDK 显式 mch_transfer，确认信息只返回收款本人。transfer 字段按用户要求合并到两份建表迁移。


## 检查局限与后续验证

Job 使用 mock，不发送真实款项；两次旧快照顺序执行模拟并发读取，不是多进程压测；抽奖红包缺口同时以代码走读确认。

建议先完成对应明细的失败用例与实现修复，再运行最小相关测试及 Pint；涉及 PostgreSQL、Redis 或渠道状态的分支使用相应环境验证。当前文件与[综合问题清单](../../todos/reviews-2026-11-16-综合问题清单.md)的条目、状态及计数一致。

