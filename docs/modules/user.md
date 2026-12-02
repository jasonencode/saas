# 用户模块（User）

> 用户与身份域：注册登录、资料地址、实名认证、身份权益、租户成员与关系链。

## 模块简介

用户域维护终端用户（`App\Models\User\User`，Sanctum `web` 守卫）及其附属数据。
它既是所有 C 端业务的“主体”，也通过 `Identity`（身份/权益）把用户与商城、财务、租户计费连接起来：身份本身可作为商品被购买，也可作为商品折扣条件。

- 代码位置：`app/Models/User`、`app/Services/User`、`app/Enums/User`、`app/Policies/User`
- 面板入口：`app/Filament/{Backend,Tenant}/Clusters/User`
- API 前缀：`/auth`（认证）、`/user`（用户中心）

## 功能简介

### 1. 账户与认证
- 认证接口：图形验证码、短信验证码、账号密码登录、租户登录、小程序手机号快捷登录、注册（`routes/apis/auth.php`）。
- 用户资料 `UserProfile`、登录记录 `LoginRecord`、短信验证码 `SmsCode`。
- 安全能力：修改密码、支付密码设置/修改/状态、登录记录查询、登出当前会话。

### 2. 地址
- 收货地址 `Address`，支持省市区级联、默认地址、增删改查。
- 地区数据来源于商城的 `Mall\Region`。

### 3. 实名认证
- 实名记录 `UserRealname`，类型 `RealnameType`：个人、企业；状态 `RealnameStatus`：待审核、通过、驳回。
- `RealnameService` 负责提交、审核通过、驳回。
- 审核通过/驳回产生领域事件，并可发送通知。

### 4. 身份与权益
- 身份 `Identity` 实现 `Orderable`、`Refundable`，可像商品一样下单购买；支持默认身份、唯一性、订阅续费、序列号、条件与规则。
- 关联：`IdentityLog`（变更前/后）、`UserIdentity`（用户持有）、`orders`（通过订单明细反查商城订单）。
- `IdentityService` 负责购买、支付后授予、续费、校验、生效身份、即将到期、条件评估、移除等。
- `IdentityChannel` 描述身份来源：自动、注册、订阅、系统、卡密。

### 5. 租户成员与关系链
- 租户成员 `UserTenant` 关联用户与租户；`TenantService::renew` 处理租户续费。
- 用户关系 `UserRelation`，`UserRelationService` 负责初始化、绑定上级、变更上级，用于推荐/分销等关系场景。
- 用户中心还聚合：账户与流水、通知、发票抬头/发票申请、身份列表（分别读取财务与内容域数据）。

## 与其他模块的联系

| 相关模块 | 关系方向 | 说明 |
|----------|----------|------|
| **Mall 商城** | 双向 | 用户是下单主体；地址、地区、订单、退款商品均与用户关联；`Identity` 作为可下单商品被商城订单引用。 |
| **Finance 财务** | 双向 | 用户账户 `UserAccount`、发票抬头与申请；账户流水类型枚举在用户域；身份购买/续费最终由订单与支付驱动。 |
| **Campaign 营销** | 双向 | 用户领券 `CouponUser`、抽奖与红包记录；营销域按用户发放与校验。 |
| **Content 内容** | 双向 | 用户发表评论、提交建议、接收站内通知。 |
| **Foundation 基础对接** | 依赖 | 短信验证码通过 `SmsService` 发送并落库；社交账号 `SocialiteAccount` 绑定用户。 |
| **System 系统** | 双向 | 用户属于租户（`Tenant` / `UserTenant`）；权限平台 `PolicyPlatform` 区分后台与租户；敏感词与事件日志由 System 提供。 |

### 关键联动流程
1. **注册登录**：`/auth` 验证码/密码/小程序登录 → 创建或匹配用户 → 签发 Sanctum Token。
2. **购买身份**：用户下单 `Identity` → 商城订单支付 → `IdentityService::grantOnPaid` 授予身份 → 写入 `IdentityLog`。
3. **实名认证**：用户提交 → `RealnameService::submit` → 后台审核 → 通过/驳回并通知。
4. **租户绑定**：用户通过 `UserTenant` 加入租户；租户续费由 `TenantService` 处理。

## 代码与入口

| 层 | 位置 |
|----|------|
| 模型 | `app/Models/User` |
| 服务 | `app/Services/User` |
| 枚举 | `app/Enums/User` |
| 策略 | `app/Policies/User` |
| 事件 | `app/Events/User` |
| 后台/租户资源 | `app/Filament/{Backend,Tenant}/Clusters/User/Resources` |

## 延伸阅读

- [实名状态](../flows/realname-status.md)、[身份折扣](../development/identity-discount.md)
- API：[认证接口](../apis/auth.md)、[用户接口](../apis/user.md)
