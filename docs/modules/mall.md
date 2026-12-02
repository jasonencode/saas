# 商城模块（Mall）

> 系统交易主链路：商品展示 → 购物车 → 下单 → 支付 → 履约 → 售后。

## 模块简介

商城域负责商品、购物车、订单、配送履约与退款售后，是整个 SaaS 的交易核心。
订单不仅是业务单据，也是 **支付** 与 **结算** 的载体：`Mall\Order` 实现 `ShouldPayment`、`ShouldSettlement`，向上承接财务与营销能力。

- 代码位置：`app/Models/Mall`、`app/Services/Mall`、`app/Enums/Mall`、`app/Policies/Mall`
- 面板入口：`app/Filament/Backend/Clusters/Mall`（运营端）、`app/Filament/Tenant/Clusters/Mall`（商家端）
- API 前缀：`/mall`

## 功能简介

### 1. 商品与目录
- 商品 `Product`、SKU `Sku`、分类 `ProductCategory`、标签 `ProductTag`、供应商 `Supplier`、专题 `Topic`、轮播 `Banner`、地区 `Region`。
- 商品状态 `ProductStatus`：待审核 / 上架 / 下架 / 驳回；后台执行审核、上架、下架（`ProductService`）。
- 履约方式 `FulfillmentType`：快递 `mail`、自提 `pickup`、虚拟 `virtual`，决定订单是否需要物流。
- 库存扣减策略 `DeductStockType`：下单扣减 `ordered` / 支付扣减 `paid`。
- 商品分类/标签复用内容域的基础表与抽象类，通过 `type` 全局作用域区分商品维度。

### 2. 购物车与下单
- 购物车 `Cart` / `CartItem`，`CartService` 负责加购、改数量、删除、清空、合并与校验。
- 下单支持购物车结算与直接下单，`OrderService` 统一入口；`OrderItemDto` 承载下单明细。
- 订单状态机 `OrderStatus`：待支付、已取消、已支付、备货中、部分发货、已发货、已签收、已完成、待自提、已核销、已退款。
- 订单动作拆分为 `OrderActions/*`（`Create`、`Pay`、`Preparing`、`Deliver`、`Sign`、`Verify`、`Complete`、`Cancel`、`ModifyAddress`、`UpdateFreight`、`DelaySign` 等），每个动作包含 `before / handle / log` 阶段，便于审计与状态校验。

### 3. 履约与配送
- 配送模板 `Delivery` / `DeliveryRule`，支持按重量、件数、体积计费（`DeliveryType`）。
- 自提点 `PickupPoint` 与自提核销；核销人记录在订单 `verified_by`。
- 物流公司 `Express`、退货地址 `ReturnAddress`、订单收货信息 `OrderAddress`、发货记录 `OrderShipping`。
- 自动流转任务：超时关闭、自动签收、自动完成、自提超时处理（见 `routes/console.php`）。

### 4. 售后与退款
- 退款单 `Refund`、退款明细 `RefundItem`、退货物流 `RefundExpress`。
- 退款类型 `RefundType`：仅退款 / 退货退款；退款状态 `RefundStatus` 覆盖申请、待退货、退货中、已收货、处理中、完成、驳回、取消、失败。
- `RefundService` 统一编排，具体动作在 `RefundActions/*`（申请、审核、驳回、寄回、确认收货、执行退款、重试、修改金额等）。
- 退款金额、运费与优惠分摊与财务退款单联动。

### 5. 店铺经营（租户侧）
- 店铺配置 `StoreConfigure`（以 `tenant_id` 为主键，含是否开通、默认快递、极速退款开关与限额等）。
- 入驻申请 `StoreApply` 与审核 `StoreService`（开通/关闭店铺、审核申请、设置默认退货地址）。
- 租户端提供 `Apply`、`Configure`、`PickupVerify` 等页面；后台端负责商品审核与全量订单管理。

### 6. 营销与秒杀接入
- 商品可关联优惠券 `Coupon` 与身份折扣 `Identity`（`product_discounts`）。
- 秒杀运行链路位于 `Mall/Seckill`：Redis 库存预占、预约、秒杀下单与释放；秒杀活动/场次/记录模型位于营销域。

## 与其他模块的联系

| 相关模块 | 关系方向 | 说明 |
|----------|----------|------|
| **User 用户** | 依赖 | 下单用户、收货地址 `User\Address`；`User\Identity` 既作为可下单商品（`OrderableResolver` 注册 `identity`），也作为商品折扣来源。 |
| **Finance 财务** | 双向 | 订单是支付业务单（`Order::paymentOrders()` 多态、`PaymentableResolver` 注册 `order`）；退款产生财务退款单；发票申请关联订单；订单完成触发结算。 |
| **Campaign 营销** | 依赖 | 订单与优惠券多对多（`coupon_order`），下单时计算/分摊/释放优惠；秒杀下单调用 `Mall\Seckill` 服务，活动数据来自营销域。 |
| **Content 内容** | 依赖 | 商品评价复用 `Content\Comment`（多态 `commentable`）；商品分类/标签继承 `Content\Category` / `Tag` 并在同一张表按类型隔离。 |
| **Foundation 基础对接** | 间接依赖 | 订单支付实际经由 Finance 调用微信支付/支付宝能力。 |
| **System 系统** | 依赖 | 租户隔离（`BelongsToTenant`）、租户模块开关 `AvailableModule::Mall`、管理员审核（`verified_by`）、事件日志、店铺配置与系统配置。 |

### 关键联动流程
1. **下单支付**：`Mall\Order` 创建 → `Finance\PaymentOrder` 以 `order` 为 paymentable → 支付回调后 `OrderService::pay()` 推进订单状态。
2. **退款**：`RefundService` 审核通过 → `Finance\PaymentRefundService` 发起渠道退款 → 回调后回写退款单状态。
3. **优惠券**：`Campaign\CouponService` 在订单预览/下单时计算折扣并分摊到 `OrderItem`，取消/退款时释放。
4. **权益商品**：用户购买 `User\Identity` 时走商城下单流程，订单完成后由结算/权益服务授予身份。

## 代码与入口

| 层 | 位置 |
|----|------|
| 模型 | `app/Models/Mall` |
| 服务 | `app/Services/Mall`（含 `OrderActions`、`RefundActions`、`Seckill`） |
| 枚举 | `app/Enums/Mall` |
| 策略 | `app/Policies/Mall` |
| 事件/通知 | `app/Events/Mall`、`app/Notifications/Mall` |
| 后台资源 | `app/Filament/Backend/Clusters/Mall/Resources` |
| 租户资源/页面 | `app/Filament/Tenant/Clusters/Mall` |

## 延伸阅读

- [订单状态流转](../flows/order-status.md)、[订单号生成](../flows/order-sequence.md)
- [退款状态流转](../flows/refund-status.md)、[RefundService API](../development/refund-service-api.md)、[退款权限](../development/refund-permissions.md)
- [履约方式](../development/fulfillment-type.md)、[身份折扣](../development/identity-discount.md)
- [秒杀系统](../development/seckill-system.md)
