# 功能对照表

说明三个上游项目的功能如何落到 PHP 版（**域魔修道·XZ**）。上游是 TypeScript 实现，本项目为 PHP 8.2 重写；生产用 MySQL 8.0，本机测试可切 SQLite。

## 1. 来自 Daoyou-master（NestJS 完整版）

| 上游功能 | PHP 版实现 | 位置 |
| --- | --- | --- |
| 邮箱注册 / 登录 / 会话 | 邮箱验证码 + 令牌会话（注册仅允许邮箱） | `AuthController`、`Auth::attempt` |
| 角色创建（灵根 / 命格 / 功法） | 同 | `CultivatorService::create` |
| 九境四阶修炼 | 同 | `Domain/Cultivation` |
| 回合制战斗 | 同，含元素克制与暴击闪避 | `Domain/Battle`、`BattleService` |
| 功法与神通 | 功法表 + 神通表 + 残卷参悟 | `dy_techniques`、`dy_skills` |
| 装备与属性计算 | 同，叠加炼体五脉加成 | `Stats::compute` |
| 炼丹 / 炼器 | 同，含熟练度与造诣 | `CraftService` |
| 坊市 / 拍卖 / 黑市 / 声望商店 | 同 | `TradeService` |
| 宗门 / 宗门任务 / 宗门商店 | 同，8 家宗门 | `SectService` |
| 镇妖塔 | 同 | `BattleService::tower` |
| 聊天 / 邮件 / 好友 / 师徒 | 同 | `SocialService` |
| 成就 / 每日任务 / 排行榜 | 同 | `ProgressService`、`RankService` |
| 灵田 / 灵兽 | 同 | `MiscService` |
| 兑换码 / 公告 / 反馈 | 同 | `MiscService`、`AdminController` |
| AI 文案与问答 | 同，未配密钥回退本地模板 | `AiService` |

## 2. 来自 daoyou-master2（Hono 轻量版）

| 上游功能 | PHP 版实现 | 位置 |
| --- | --- | --- |
| 轻量路由与中间件 | 自研 `Router` / `Request` / `Response` | `app/Http` |
| 统一错误响应 | `ApiException` + 全局处理器 | `app/Core`、`bootstrap.php` |
| 战斗数值（battle-v5/v6） | 重写为 `Battle` + `BattleService`，保留克制、暴击、技能与多回合结构 | `app/Domain/Battle.php` |
| 分页列表 | `Util::paging` | `app/Support/Util.php` |
| 管理端接口 | `AdminController` | `app/Controllers/Admin` |

## 3. 来自 Daoyou-Yanji-master（衍极界分支）

| 上游功能 | PHP 版实现 | 位置 |
| --- | --- | --- |
| 天灵秘境 | 秘境配置表 + 逐关推进 | `SecretRealmService` |
| 可配置秘境奖励 | `rewards` JSON 字段 | `dy_secret_realms` |
| 秘境冷却 | `cooldown_hours` + 冷却计算 | `SecretRealmService::cooldownLeft` |
| 跨服切磋 | 站点表 + HMAC 签名 | `FederationService` |
| 跨服站点管理 | 后台「跨服」页 | `AdminController::savePeer` |
| 移动端后台 | 响应式单页后台 | `public/assets/views.js` |

## 4. 三包并集补齐的二期模块

| 能力 | 说明 | 位置 |
| --- | --- | --- |
| 气力（体力） | 上限 240、每 360 秒回 1 点、按玩法扣费、聚灵符补充、惰性结算 | `StaminaService` |
| 炼体五脉 | 皮肤 / 筋骨 / 脏腑 / 气血 / 元神，七重境界，加成攻防血与法术命中 | `ProgressionService`、`Stats` |
| 客栈 / 洗髓 / 命格重塑 | 付费回血、随机换灵根、付费换命格 | `ProgressionService` |
| 顿悟 / 藏经阁抽取 | 突破得顿悟点，顿悟换神通或属性；灵石抽残卷 | `ProgressionService` |
| 主线剧情 12 章 | 四幕 + 终幕，目标含打坐 / 炼丹 / 拜宗 / 登塔 / 境界 / 剧情战 | `StoryService`、`dy_story_chapters` |
| 世界传闻 | 领域事件自动生成，按频道归档，定时清理 | `HookService`、`RumorService` |
| 地图传送 | 五处地点，按境界解锁并收灵石 | `StoryService::transfer`、`GameData::AREAS` |
| 百晓百科 | 术语 / 地点 / 物品 / 宗门 / 妖兽 / 妖王 | `dy_baixiao_entries` |
| 材料图鉴 | 收集材料后鉴定解锁 | `ContestService::library` |
| 云游商人 | 每日刷新 4 件货品，仅当日停留 | `StoryService::refreshWanderer` |
| 围猎妖王 | 8 只 BOSS，全服共享血量，按伤害分红，每日 3 次出手 | `HuntService`、`dy_hunt_*` |
| 组队 | 创建 / 加入 / 离开，围猎展示队伍 | `HuntService`、`dy_parties` |
| 魔潮入侵 | 按波次的全服击杀目标，出关除魔累计贡献 | `HuntService`、`dy_invasions` |
| 丹药大赛 | 每日赛题、提交评分、日终评奖发邮件 | `ContestService`、`dy_alchemy_contest*` |
| 押注战 | 每日 3 场，红蓝下注，5 分钟结算分红 | `ContestService`、`dy_bet_*` |
| 铭刻 | 装备附加词条，材料按品质折算 | `ContestService`、`dy_inscriptions` |
| 在线动态 | 记录最近在线，洞府展示 | `dy_presence` |

## 5. 本项目新增

- Docker 部署（`php:8.2-apache` + `mysql:8.0`）
- `bin/install.php` 一键建表与种子数据，可顺带创建管理员
- `bin/smoke_test.php` HTTP 冒烟测试（注册 → 创角 → 主要接口）
- **SQLite 兼容层**：`SqliteCompat` 把 MySQL 方言改写成 SQLite，本机零安装可跑
- 六组定时任务：拍卖结算、押注结算、坊市刷新、每日重置（含大赛评奖与商人刷新）、排行奖励、数据清理
- **可配置发信**：SMTP 账号与授权码只从 `.env` / 环境变量读取，仓库内不含任何真实凭据
- 原创水墨风前端，无构建步骤；静态资源带 `?v=` 版本号
- `/api/health-check` 健康检查
- 以 AGPL-3.0 开源

## 6. 未纳入本版的内容

- 上游的 React 组件库与构建工具链
- Redis 缓存、NATS 消息队列、PostgreSQL 专属查询
- 上游的部署脚本与 CI 配置

这些能力在 PHP 版中由数据库表、定时任务与单进程架构替代，功能面保持等价，实现方式不同。
