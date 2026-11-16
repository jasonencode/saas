# Mall检查报告

> **修复回填说明**：审计日期、原测试基线与代码事实保留修复前快照；当前进度以 ✅/⏳ 明细和最新验证为准。15 项实现与正式回归已完成，按用户要求分批提交；未推送。

- **最终验证**：全量 1506 passed / 2 skipped（4208 assertions），正确隔离 PG 综合 45 passed（210 assertions）；Pint passed。详见[验证证据](13-验证证据.md)。

- **检查日期**：2026-11-16；代码基线 `858a50c8`。
- **检查范围**：商品/SKU、购物车、预览/建单、订单支付/履约/核销、售后与退款、商城开通、秒杀建单编排及两面板 Mall 资源。
- **检查方式**：订单关键状态流转和库存占用走读；实跑全量现有 Mall 测试，另用库存边界与数据库写失败观察关键异常。
- **测试基线**：本轮 `php artisan test --compact` → **1468 passed / 3 failed / 2 skipped**（4043 assertions，263.60s）。购物车库存观察、秒杀绑定失败观察均通过（确认错误行为）；现有 ProductDiscountTest 三条失败另见测试报告。完整命令、失败点和观察源码见[验证证据](13-验证证据.md)。
- **与上一轮关系**：对照 [2026-11-14 总览](../2026-11-14/00-总览-全模块检查.md)和[旧遗留清单](../../todos/reviews-2026-11-14-遗留问题-2026-11-15.md)。当前发现以本轮具体证据为准，旧完成数量不作为本轮测试结果。
- **变更说明**：已完成本轮修复并分批提交，新增回归覆盖相关行为；未新增依赖、未推送。

| 模块 | P0 | P1 | P2 | P3 | 修复结果 | 一句话结论 |
|---|---:|---:|---:|---:|---|---|
| Mall | 0/0 | 1/1 | 1/1 | 0/0 | 2/2 | 本轮 2 项已修复并通过相关回归。 |
| **合计** | 1/1 | 7/7 | 7/7 | 0/0 | 15/15 | 已修复 15 条，待修复 0 条。 |

> 单元格为“已修复/发现数”；分子只计已验证修复。本轮发现初版均为 ⏳。P0 严重、P1 高、P2 中、P3 低。跨域同源问题只计归属模块一次。

## 模块分析与已核验路径

| 核验路径 | 当前事实与检查结论 | 现有回归（本轮全量运行） |
|---|---|---|
| 订单创建 | [app/Services/Mall/OrderActions/CreateOrder.php:137](../../../app/Services/Mall/OrderActions/CreateOrder.php#L137)：普通订单主记录、订单项与资源占用有事务；秒杀在外层完成后再绑定记录，异常跨事务问题见 MALL-35。 | [tests/Feature/Mall/SkuStockDeductionTest.php](../../../tests/Feature/Mall/SkuStockDeductionTest.php) |
| 商城开通 | [app/Services/Mall/StoreService.php:31](../../../app/Services/Mall/StoreService.php#L31)：直接开通在事务内记 store.opened 审计；保留有权限运营者确认即审批的用户决策。 | [tests/Feature/Mall/StoreOpeningAuditTest.php](../../../tests/Feature/Mall/StoreOpeningAuditTest.php) |
| 履约与售后 | [app/Services/Mall/OrderActions/Verify.php:1](../../../app/Services/Mall/OrderActions/Verify.php#L1)：核销操作者归属、退款申请/审批/完成链路与金额、库存、优惠券释放相关回归纳入本轮全量运行。 | [tests/Feature/Mall/RefundOperationsTest.php](../../../tests/Feature/Mall/RefundOperationsTest.php) |
| 门禁与折扣 | [app/Http/Middleware/EnsureStoreIsOpened.php:27](../../../app/Http/Middleware/EnsureStoreIsOpened.php#L27)：店铺未开通或租户未解析时拒绝；三个旧折扣用例未满足前提，归 TST-05，不重复计 Mall 业务问题。 | [tests/Feature/Mall/ProductDiscountTest.php](../../../tests/Feature/Mall/ProductDiscountTest.php) |

现有回归通过只证明各用例覆盖的分支；不能替代本轮列出的缺失场景。全量的三条失败统一归 TST-05，PostgreSQL 专组失败归 TST-03。

## 问题明细

### MALL-34 购物车重复添加未按累计数量校验库存 [P2] ✅ 已修复

- **位置**：[app/Services/Mall/CartService.php:198](../../../app/Services/Mall/CartService.php#L198)、[app/Services/Mall/CartService.php:205](../../../app/Services/Mall/CartService.php#L205)、[app/Services/Mall/CartService.php:214](../../../app/Services/Mall/CartService.php#L214)。
- **代码事实**：addItem() 只校验本次 qty；合并已有购物车项后，只检查 newQty 是否超过 9999，没有再次与 SKU 库存比较。
- **触发与复现**：SKU 库存为 5，对同一购物车连续两次添加 3；两次均成功，购物车数量变成 6，库存仍为 5。
- **影响**：添加成功的数量超过可售库存，预览/下单才失败，购物车接口与数量更新接口的校验不一致。
- **建议**：合并前对累计 newQty 执行库存校验，补重复添加的边界用例。
- **验证**：先运行失败回归；CartStockTest + InvoiceServiceTest + InvoiceApiTest + ProductDiscountTest + CartServiceTest → 45 passed，129 assertions；Pint passed。
- **与旧轮关系**：本轮新增。
- **局限**：下单仍有库存检查；本用例没有证明最终订单超卖。
- **修复结果**：✅ 2026-11-16。购物车重复添加前按累计数量校验库存，拒绝时保留原数量且不扣库存。

### MALL-35 秒杀订单绑定失败后订单保留而活动名额已回补 [P1] ✅ 已修复

- **位置**：[app/Services/Mall/Seckill/SeckillOrderService.php:64](../../../app/Services/Mall/Seckill/SeckillOrderService.php#L64)、[app/Services/Mall/Seckill/SeckillOrderService.php:82](../../../app/Services/Mall/Seckill/SeckillOrderService.php#L82)、[app/Services/Mall/Seckill/SeckillReservationService.php:20](../../../app/Services/Mall/Seckill/SeckillReservationService.php#L20)、[app/Services/Mall/OrderActions/CreateOrder.php:137](../../../app/Services/Mall/OrderActions/CreateOrder.php#L137)、[app/Services/Mall/Seckill/RedisSeckillStockCounter.php:126](../../../app/Services/Mall/Seckill/RedisSeckillStockCounter.php#L126)。
- **代码事实**：普通建单事务完成后才 markOrdered()；绑定失败进入 catch，仅 release 秒杀预留记录，没有回滚已创建订单或同步取消订单。
- **触发与复现**：虚拟商品使用下单减库存；SQLite trigger 在 seckill_records 的 order_id 更新为非空时抛错。调用秒杀建单得到异常后，订单仍有 1 条、SKU 100→99，预留记录 Cancelled 且 order_id=null，sold=0、Redis 剩余名额恢复为 5。
- **影响**：失败请求留下可见订单，订单与活动限购/名额脱节；重试可重新占名额，失败订单也无法通过关联记录正常回补。
- **建议**：使建单与预留记录绑定共享数据库事务；Redis 的回补按提交/回滚结果执行。若采用补偿，需同时取消已创建订单并恢复库存，且保持幂等。
- **验证**：SQLite 触发器注入绑定失败，先复现订单残留；SeckillOrderTest → 7 passed，24 assertions；Pint passed。
- **与旧轮关系**：本轮新增；归属秒杀建单编排，Campaign 只交叉引用。
- **局限**：异常通过真实 SQLite 写入失败注入，Redis 使用测试 DB 15；没有把未实证的 Redis 并发竞态列为另一条问题。
- **修复结果**：✅ 2026-11-16。订单创建及秒杀记录绑定共用事务；绑定失败回滚订单和下单扣库存，再释放名额。


## 检查局限与后续验证

未进行真实物流、扫码设备、支付渠道或高并发压测；已验证补偿错误，不将未验证的 Redis 竞态推断为实际超卖。

建议先完成对应明细的失败用例与实现修复，再运行最小相关测试及 Pint；涉及 PostgreSQL、Redis 或渠道状态的分支使用相应环境验证。当前文件与[综合问题清单](../../todos/reviews-2026-11-16-综合问题清单.md)的条目、状态及计数一致。

