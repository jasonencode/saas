# 内容模块（Content）

> 内容与互动域：文章内容、分类标签、评论、单页、反馈、版本与站内通知。

## 模块简介

内容域负责可发布、可互动的内容资产，并统一承载“用户发声”的入口（评论、意见建议）。
其中分类 `Category`、标签 `Tag` 是**抽象基类**，同时被商城域继承复用；评论 `Comment` 是多态模型，同时服务内容与商品。

- 代码位置：`app/Models/Content`、`app/Services/Content`、`app/Enums/Content`、`app/Policies/Content`
- 面板入口：`app/Filament/{Backend,Tenant}/Clusters/Content`
- API 前缀：`/contents`

## 功能简介

### 1. 内容与目录
- 内容 `Content` 实现 `ShouldComment`，支持分类、标签、封面、排序、状态与软删除。
- 分类 `ContentCategory` / 标签 `ContentTag` 继承抽象基类 `Category` / `Tag`，按 `CategoryType::Content`、`TagType::Content` 区分。
- 内容状态沿用通用 `HasEasyStatus`；分类/标签支持层级、首页展示、排序。

### 2. 评论
- 评论 `Comment` 为多态模型（`commentable`），同时支持内容与商品。
- 评论列表、发表、后台管理与删除；评论带通用状态（`HasEasyStatus`）与软删除；发表走登录鉴权、频控与评论限流。
- 评论内容可经过敏感词过滤/审核（敏感词能力来自 System）。

### 3. 单页
- 单页 `SinglePage` 用于关于我们、协议、帮助等静态页面，按 `slug` 查询。

### 4. 意见建议
- 建议单 `Suggest` + 消息 `SuggestMessage`，形成“提交—回复—追加”的对话式反馈。
- 状态 `SuggestStatus`：待处理、已解决、已关闭；类型 `SuggestType`：功能、缺陷、账号、其他。
- `SuggestService` 负责创建、追加用户消息、客服回复、关闭与重开。

### 5. App 版本
- 版本 `AppVersion`，平台 `PlatformType`：Android、iOS、Android Pad、iPad、微信小程序。
- `AppVersionService` 支持立即发布、定时发布、取消发布；开放接口 `/app_version` 供客户端检查更新。

### 6. 站内通知与访问统计
- 通知 `Notification` 继承 Laravel `DatabaseNotification`，作为站内消息模型；用户侧通知 API 在 User 模块。
- `TrackVisitService` 记录与统计内容访问量。

## 与其他模块的联系

| 相关模块 | 关系方向 | 说明 |
|----------|----------|------|
| **User 用户** | 双向 | 评论/建议的作者与用户；用户侧“我的通知、我的反馈”接口读取本域数据。 |
| **System 系统** | 依赖 | 内容审核与操作人使用后台管理员 `Administrator`；敏感词 `Sensitive` 与 `SensitiveService` 位于 System（其策略 `SensitivePolicy` 放在 Content 命名空间）；租户隔离与模块开关 `AvailableModule::Content`。 |
| **Mall 商城** | 被依赖 | 商城商品评论复用 `Content\Comment`；`ProductCategory`、`ProductTag` 继承本域的 `Category`、`Tag`。 |
| **Foundation 基础对接** | 间接 | 内容封面、附件上传走 Foundation 的上传能力。 |
| **Finance 财务** | 间接 | 发票、退款等通知通过站内通知触达用户。 |

### 关键联动流程
1. **商品评价**：用户在商城对商品发表评论 → 写入多态 `Comment` → 内容域与商城域共同消费同一份评论数据。
2. **分类/标签复用**：内容与商品共用 `categories`、`tags` 表，通过类型全局作用域隔离，避免重复建模。
3. **反馈闭环**：用户提交建议 → 后台回复 → 用户追加消息 → 关闭/重开，状态由 `SuggestService` 维护。

## 代码与入口

| 层 | 位置 |
|----|------|
| 模型 | `app/Models/Content` |
| 服务 | `app/Services/Content` |
| 枚举 | `app/Enums/Content` |
| 策略 | `app/Policies/Content` |
| 后台资源 | `app/Filament/Backend/Clusters/Content/Resources` |
| 租户资源 | `app/Filament/Tenant/Clusters/Content/Resources` |

## 延伸阅读

- [建议状态流转](../flows/suggest-status.md)
- 分类/标签类型：`App\Enums\Content\CategoryType`、`App\Enums\Content\TagType`
- API：[内容接口](../apis/content.md)
