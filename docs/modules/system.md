# 系统模块（System / Setting）

> 平台底座：多租户、管理员权限、系统配置、日志、队列与敏感词。

## 模块简介

系统域为所有业务域提供共享的基础能力：租户隔离与模块开通、后台/租户两套管理员权限、系统配置、风控词库与可观测性。
在 Filament 面板中，系统域以 **Setting** 聚类的形式呈现，集中承载运营运维类资源。

- 代码位置：`app/Models/System`、`app/Services/System`、`app/Enums/System`、`app/Policies/System`
- 面板入口：`app/Filament/Backend/Clusters/Setting`（运营端）、`app/Filament/Tenant/Clusters/Setting`（租户端，角色/员工）
- 认证守卫：`web`（用户 API）、`backend`、`tenant`（两个面板）

## 功能简介

### 1. 多租户与模块开通
- 租户 `Tenant`：面板租户主体，提供租户名称/头像、当前租户标签、过期判断。
- 模块开通：`config.modules` 映射为 `AvailableModule` 枚举（`mall`、`content`、`campaign`、`finance`、`user`、`foundation`），`Tenant::hasModule()` 控制租户面板聚类是否可见；未配置时默认不启用模块。
- 租户与管理员/用户关联：`AdministratorTenant`、`UserTenant`；租户店铺配置由商城域 `StoreConfigure` 承载（`tenant_id` 主键）。
- 租户过期由 `EnsureTenantNotExpired` 中间件拦截。

### 2. 管理员与权限
- 管理员 `Administrator`，类型 `AdminType`：运营管理员、租户管理员。
- 角色 `AdminRole`、角色权限 `AdminRolePermission`、管理员角色 `AdministratorRole`。
- 权限平台 `PolicyPlatform`：后台、租户、两者；权限类型 `PolicyType`：页面、按钮。
- 策略统一继承 `App\Contracts\Policy`，方法通过 `#[PolicyName]` 与 `hasPermission()` 校验；面板 `strictAuthorization(false)`，新增资源必须补策略。

### 3. 配置与风控
- 系统配置 `System`（键值配置）。
- 黑名单 `BlackList`，`BlackListService` 负责缓存清理与黑名单判断。
- 敏感词 `Sensitive`，`SensitiveService` 提供包含判断、查找、批量导入与过滤；模型在 System，策略 `SensitivePolicy` 位于 Content 命名空间，后台资源挂在 Content 聚类。

### 4. 可观测性与运维
- API 日志 `ApiLog`、事件日志 `EventLog`、计划任务日志 `ScheduleRunLog`。
- 队列失败 `FailedJob`、任务批次 `JobBatch`；后台提供 `HorizonMonitor` 页面与 `ScheduleRunOverviewWidget`。
- 导入/导出资源（`Imports`、`Exports`）。
- 计划任务统一定义在 `routes/console.php`，全部使用 `onOneServer()`（生产依赖 Redis 锁）：队列清理、Token 清理、模型清理、订单自动关闭/签收/完成、秒杀同步与对账、红包过期与转账对账、抽奖过期、支付单过期、退款对账、身份过期、优惠券过期等。
- 任务来源/状态枚举：`ScheduleRunSource`（计划/手动）、`ScheduleRunStatus`（运行中/成功/失败）。

## 与其他模块的联系

| 相关模块 | 关系方向 | 说明 |
|----------|----------|------|
| **所有业务模块** | 被依赖 | 提供租户隔离（`BelongsToTenant`）、模块开关、管理员身份、事件日志、敏感词与黑名单；业务面板资源普遍挂在各自的租户聚类下。 |
| **User 用户** | 双向 | 管理员与用户、租户成员 `UserTenant` 关联；权限平台区分后台与租户；租户续费由 `TenantService` 处理。 |
| **Mall 商城** | 双向 | 租户店铺配置 `StoreConfigure` 属于商城域，`Tenant::storeConfigure()` 与其一对一关联；商城的后台审核使用 `Administrator`。 |
| **Content 内容** | 双向 | 敏感词模型在 System、策略与后台资源在 Content；内容审核使用管理员。 |
| **Foundation 基础对接** | 依赖 | 渠道配置按租户隔离，受 `AvailableModule::Foundation` 控制。 |
| **Finance / Campaign** | 被依赖 | 支付、退款、红包、结算等操作依赖租户、管理员审批与事件日志。 |

### 关键联动流程
1. **租户开通**：运营端设置租户模块 → 租户登录后面板按 `hasModule` 显示对应聚类。
2. **权限校验**：请求进入策略 → `#[PolicyName]` 标注的方法 → `hasPermission()` 查询角色权限。
3. **统一日志**：各域服务调用 `EventLogService::write` 记录关键操作，后台 `EventLogs` 可检索。
4. **风控过滤**：内容/昵称等文本经 `SensitiveService` 过滤；黑名单请求经 `BlackListService` 拦截。

## 代码与入口

| 层 | 位置 |
|----|------|
| 模型 | `app/Models/System` |
| 服务 | `app/Services/System` |
| 枚举 | `app/Enums/System` |
| 策略 | `app/Policies/System` |
| 运营端资源 | `app/Filament/Backend/Clusters/Setting/Resources` |
| 租户端资源 | `app/Filament/Tenant/Clusters/Setting/Resources` |
| 计划任务 | `routes/console.php` |

## 延伸阅读

- [计划任务日志](../development/schedule-log.md)
- [模型缓存分析](../development/model-caching-analysis.md)
- [Searchable Trait](../development/searchable-trait.md)
