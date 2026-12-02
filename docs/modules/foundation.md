# 基础对接模块（Foundation）

> 第三方能力接入层：微信生态、支付宝、阿里云、短信、文件上传、社交登录。

## 模块简介

基础对接域封装外部平台的账号、密钥与调用逻辑，是其他业务域依赖的“能力提供方”。
每个租户可独立配置自己的渠道凭据；业务域只调用本域服务，不直接接触第三方 SDK 细节。

- 代码位置：`app/Models/Foundation`、`app/Services/Foundation`、`app/Enums/Foundation`、`app/Policies/Foundation`
- 面板入口：`app/Filament/{Backend,Tenant}/Clusters/Foundation`
- API 前缀：无独立前缀，主要作为内部服务与配置被调用

## 功能简介

### 1. 微信生态
- 公众号 `Wechat`、小程序 `WechatMini`、微信支付 `WechatPayment` 的租户级配置。
- `WechatService` 提供连接测试；`WechatPaymentService` 提供下单、退款、退款查询、关单、企业付款到零钱（红包）、红包查询、支付初始化与回调处理。
- 微信支付是财务域支付/退款与营销域红包发放的底层通道。

### 2. 支付宝
- 支付宝配置 `Alipay`；`AlipayService` 提供支付初始化、支付、回调处理与退款。

### 3. 阿里云
- 阿里云账号 `Aliyun`，以及 ECS `AliyunEcs`、DNS `AliyunDns`、域名 `AliyunDomain` 资源。
- 相关枚举：`AliyunDnsType`（A/AAAA/CNAME/TXT）、`AliyunDomainStatus`、`AliyunInstanceChargeType`。
- 用于域名、解析与云资源的可视化配置与状态查看。

### 4. 短信
- `SmsService` 负责验证码发送、普通短信发送与验证码校验。
- 验证码落库在 `User\SmsCode`，场景 `SmsChannel`：登录、注册、找回密码。

### 5. 文件上传与存储
- `UploadService::save` 统一保存上传文件，模型 `UploadFile`。
- 可见性 `FileVisibility`：公开/私有；面板全局默认公开，可按需覆盖。
- 提供实名图片、单图、多图等上传入口（`/system/upload/*`）。

### 6. 社交登录
- 社交平台 `Socialite` 配置与第三方账号绑定 `SocialiteAccount`。
- 支持平台 `SocialiteProvider`：支付宝、抖音、QQ、淘宝、微信。

### 7. 搜索语言
- `SearchLanguage` 枚举（simple / english / chinese）由 `App\Models\Traits\Searchable` 使用，用于搜索索引的语言/分词配置。

## 与其他模块的联系

| 相关模块 | 关系方向 | 说明 |
|----------|----------|------|
| **Finance 财务** | 被依赖 | 微信/支付宝支付、退款、回调处理由本域提供；财务不直接调用第三方 SDK。 |
| **Campaign 营销** | 被依赖 | 微信红包发放与对账依赖 `WechatPaymentService`。 |
| **User 用户 / Auth** | 被依赖 | 短信验证码通过 `SmsService` 发送并写入 `User\SmsCode`；社交登录绑定 `SocialiteAccount` 关联用户。 |
| **Content / System** | 被依赖 | 图片、附件上传统一走 `UploadService` 与 `UploadFile`。 |
| **System 系统** | 依赖 | 渠道配置按租户隔离，受租户模块开关 `AvailableModule::Foundation` 控制；操作人来自后台管理员。 |
| **User 用户** | 依赖 | 短信服务需要用户手机号与验证码模型（`App\Models\User\SmsCode`、`App\Enums\User\SmsChannel`）。 |

### 关键联动流程
1. **支付回调**：第三方回调 → `WechatPaymentService::handleNotify` / `AlipayService::handleNotify` → 交由财务标记支付结果。
2. **短信验证码**：业务请求发送 → `SmsService::sendCode` → 写入 `User\SmsCode` → 校验时 `verifyCode`。
3. **文件上传**：业务上传 → `UploadService::save` → 写入 `UploadFile` 并返回可访问地址。

## 代码与入口

| 层 | 位置 |
|----|------|
| 模型 | `app/Models/Foundation` |
| 服务 | `app/Services/Foundation` |
| 枚举 | `app/Enums/Foundation` |
| 策略 | `app/Policies/Foundation` |
| 后台/租户资源 | `app/Filament/{Backend,Tenant}/Clusters/Foundation/Resources` |

> 说明：`BlockChain` 域在 `AGENTS.md` 中被提及，但当前代码库没有对应的模型/服务目录，故未单列模块。
