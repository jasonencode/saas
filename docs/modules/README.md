# 模块文档

> 按业务域说明各模块的定位、核心功能与模块间联系，用于快速建立系统整体认知。
> 本文档只描述模块层面的职责与关系；具体接口、字段与状态机细节见 `docs/apis`、`docs/development`、`docs/flows`。

## 文档索引

| 文档 | 模块 | 一句话定位 |
|------|------|-----------|
| [mall.md](mall.md) | 商城 Mall | 商品、购物车、订单、履约与售后交易主链路 |
| [finance.md](finance.md) | 财务 Finance | 支付、退款、账户、充值提现、发票、结算 |
| [content.md](content.md) | 内容 Content | 内容、分类标签、评论、单页、反馈、版本与通知 |
| [campaign.md](campaign.md) | 营销 Campaign | 优惠券、抽奖、红包、秒杀活动 |
| [foundation.md](foundation.md) | 基础对接 Foundation | 微信/支付宝/阿里云、短信、上传、社交登录 |
| [user.md](user.md) | 用户 User | 用户、地址、实名、身份权益、租户成员、关系链 |
| [system.md](system.md) | 系统 System（Setting 面板） | 租户、管理员权限、配置、日志、队列与敏感词 |

## 模块总览

系统按 **7 个业务域** 组织，代码分别位于 `app/{Models,Services,Enums,Policies,Events,Notifications}/<域>`。
运营端 `backend` 与租户端 `tenant` 两个 Filament 面板按域划分为 `Clusters/<域>`，另有一个 `Setting` 面板聚类专门承载 System 域的运维配置能力。

| 域 | 模型数 | 服务数 | 后台面板 | 租户面板 |
|----|--------|--------|----------|----------|
| Mall | 26 | 9 + Order/Refund/Seckill 动作类 | 全量经营与审核 | 商家经营（含入驻、店铺配置、自提核销） |
| Finance | 14 | 12 | 全量财务 | 租户财务 |
| Content | 11 | 3 | 全量内容 | 租户内容 |
| Campaign | 13 | 4 | 全量活动 | 租户活动 |
| Foundation | 11 | 5 | 渠道配置 | 租户渠道配置 |
| User | 11 | 4 | 全量用户 | 租户用户与权益 |
| System | 14 | 3 | 系统设置 | 角色等有限配置 |

> 租户面板的每个业务聚类都通过 `Tenant::hasModule(AvailableModule::*)` 控制是否显示，租户可开通的模块由 `AvailableModule` 枚举定义：`mall`、`content`、`campaign`、`finance`、`user`、`foundation`。

## 全局依赖关系

箭头 `A → B` 表示 A 在代码或业务上依赖 B（依据跨域类引用与模型关联整理）。

```
                    ┌──────────────────────────────┐
                    │        Foundation            │  渠道/短信/上传/社交登录
                    └───────▲──────────▲───────────┘
                            │          │
        ┌───────────────────┘          └──────────────────┐
        │                                                 │
┌───────┴────────┐      ┌──────────────┐          ┌────────┴───────┐
│    Finance     │◄─────┤    Mall      │◄─────────┤   Campaign      │
│ 支付/退款/账户 │      │  订单/履约   │          │ 券/抽奖/红包   │
└───────▲────────┘      └──────▲───────┘          └────────▲───────┘
        │                      │                           │
        │              ┌───────┴────────┐                  │
        └──────────────┤     User       ├──────────────────┘
                       │ 用户/身份/地址 │
                       └───────▲────────┘
                               │
                       ┌───────┴────────┐
                       │     System     │  租户/权限/配置/日志/敏感词
                       └───────▲────────┘
                               │
                       ┌───────┴────────┐
                       │    Content     │  内容/分类标签/评论/反馈
                       └────────────────┘
```

### 依赖矩阵（行依赖列）

| ↓ 依赖 → | Mall | Finance | Content | Campaign | Foundation | User | System |
|----------|:----:|:-------:|:-------:|:--------:|:----------:|:----:|:------:|
| **Mall** | — | ✓ | ✓ | ✓ | 间接 | ✓ | ✓ |
| **Finance** | ✓ | — | | | ✓ | ✓ | ✓ |
| **Content** | | | — | | | ✓ | ✓ |
| **Campaign** | ✓ | ✓ | | — | ✓ | ✓ | |
| **Foundation** | | | | | — | ✓ | |
| **User** | ✓ | ✓ | ✓ | ✓ | ✓ | — | ✓ |
| **System** | ✓ | | ✓ | | | ✓ | — |

> 说明：Foundation 自身的域内依赖很弱，但它是其他模块的“能力提供方”；Content 的 `Category` / `Tag` 是抽象基类，Mall 的 `ProductCategory` / `ProductTag` 继承它们并在同一张表上按 `type` 区分。

## 跨模块核心机制

1. **租户与模块开关**：`System\Tenant` 是全局隔离与计费/续费主体；`config.modules` 决定租户可用的业务模块，面板聚类与接口能力据此显隐。
2. **交易主链路**：`User` 下单 → `Mall` 生成订单 → `Finance` 创建支付单并回调 → `Mall` 订单状态推进 → `Campaign` 优惠券分摊/核销 → `Finance` 结算/退款 → `Mall` 售后。
3. **支付与退款多态**：`Finance\PaymentOrder` 通过 `paymentable` 关联 `Mall\Order` / `RechargeOrder`；`Finance\PaymentRefund` 通过 `source` 关联 `Mall\Refund`。
4. **权益与结算**：`Finance\Plan` 配置 `Task`，产生 `Voucher` 结算凭据；结算任务可授予 `User\Identity` 权益，支付成功是触发点之一。
5. **内容复用**：`Content\Comment` 作为多态评论模型同时服务内容与商品；`Content\Category` / `Tag` 作为基础表同时服务内容域与商城域。
6. **统一日志与风控**：`System\EventLogService` 被多个域写入；`System\SensitiveService` 提供敏感词过滤；`System\BlackListService` 提供黑名单校验。

## 维护约定

- 新增业务域时：在 `app/{Models,Services,Enums,Policies}` 下建立同名目录，并在本目录新增 `<域>.md`，同时更新本 README 的索引、总览与依赖矩阵。
- 模块间新增依赖时，请同步更新对应模块文档的「与其他模块的联系」。
- 文档只描述“稳定职责与关系”，不逐字段罗列表结构，避免与迁移文件重复。
