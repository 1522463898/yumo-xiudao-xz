# 域魔修道·XZ · PHP 版

[![License: AGPL v3](https://img.shields.io/badge/License-AGPL_v3-blue.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.2-777bb4.svg)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8.0-4479a1.svg)](https://www.mysql.com/)

源码仓库：<https://github.com/1522463898/yumo-xiudao-xz>

一个以 **PHP 8.2** 重写的网页文字修仙游戏，数据库可选 **MySQL 8.0（生产）** 或 **SQLite（本机测试，免安装）**。功能面合并自三个上游项目：

- `Daoyou-master`：NestJS + React 的完整版
- `daoyou-master2`：Hono + Bun 的轻量版
- `Daoyou-Yanji-master`：衍极界分支（天灵秘境、可配置秘境奖励、跨服切磋）

本项目没有移植它们的 TypeScript 代码，而是用同一套玩法与数值口径重写为自研 PHP 单体应用：自带微框架（路由 / 请求 / 响应 / 鉴权 / 数据库），前端为原生 JS 的水墨风单页应用，无构建步骤。

---

## 一、功能一览

| 模块 | 内容 |
| --- | --- |
| 账号 | **仅邮箱注册**：邮箱 + 验证码 + 密码；登录、退出、重置密码、会话令牌 |
| 角色 | 灵根（金木水火土风雷冰）、命格、道号、属性点分配、AI 角色背景 |
| 修炼 | 打坐、闭关、突破（九境四阶）、修为与境界压制、**气力（体力）体系** |
| 炼体 | **五脉（皮肤 / 筋骨 / 脏腑 / 气血 / 元神）× 七重境界**，淬炼加成攻防血与法术命中 |
| 战斗 | 回合制战斗、暴击 / 闪避 / 元素克制、野外历练、论剑切磋、镇妖塔、竞技场、押注战 |
| 炼制 | 炼丹、炼器、**铭刻词条**、材料图鉴、丹药大赛 |
| 物品 | 物品库、储物袋、装备 / 卸下、丹药、符箓、残卷参悟神通 |
| 交易 | 坊市系统商店、玩家寄售、拍卖行（出价 / 一口价）、黑市、声望商店、**云游商人每日货架** |
| 宗门 | 拜入 / 退出（**8 家宗门**）、宗门任务、宗门商店、职位晋升、宗门频道 |
| 秘境 | 天灵秘境、落霞洞天、万妖窟；守卫 + 首领 + 可配置奖励 + 冷却 |
| 世界 | **12 章主线剧情**（打坐 / 炼丹 / 拜宗 / 登塔 / 剧情战多类目标）、世界传闻、地图传送、百晓百科 |
| 围猎 | **8 只围猎妖王**（全服共享血量、按伤害分红）、组队、**魔潮入侵**（按波次累计击杀） |
| 养成 | 灵田种植、灵兽驯服 / 喂养 / 出战、客栈休息、洗髓换根、命格重塑、顿悟、藏经阁抽取 |
| 社交 | 世界 / 宗门聊天、邮件（含附件）、道友、师徒、修行日志、在线动态 |
| 成长 | 每日任务、成就、排行榜（境界 / 战力 / 镇妖塔 / 灵石 / 胜场 / 贡献） |
| 运营 | 公告、兑换码、功德簿、意见反馈、AI 问答与文案生成、全服邮件 |
| 跨服 | 跨服站点管理、签名校验的跨服切磋 |
| 后台 | 总览、修士管理、战报、公告、兑换码、秘境配置、设置、跨服站点、AI 日志 |

### 二期新增（合并三包时补齐）

- **气力**：上限 240，每 6 分钟回 1 点，各玩法按表扣费（打坐 1、秘境 50、除魔 40、围猎 10、淬炼 2…），聚灵符可快速补充。
- **主线 12 章**：从「矿谷中的少年」到「长生」，按幕推进，章节有境界门槛与多类目标，完成后发修为 / 灵石 / 物品并解锁下一章。
- **世界传闻**：由战斗、突破、押注、主线等事件自动生成，按频道归档并定时清理。
- **百晓**：术语 / 地点 / 物品 / 宗门 / 妖兽 / 妖王六类词条，取自上游内容。
- **围猎妖王**：8 只 BOSS（3–30 级），全服共享气血，每次出手消耗气力并记录个人伤害，击杀后按贡献分红。
- **魔潮入侵**：按波次推进的全服目标（本波 200 击杀），出关除魔消耗 40 气力并累计贡献。
- **丹药大赛**：每日赛题，提交丹药按品质 / 熟练度 / 运气评分，日终评奖并发邮件。
- **押注战**：每日 3 场 NPC 或真人切磋，红蓝双方下注，5 分钟后结算，按池分红。
- **铭刻**：为装备附加词条，材料按品质折算份数，次数越多消耗越大。

---

## 二、本机快速体验（SQLite，无需安装 MySQL）

```bash
cd daoyou-php
cp .env.example .env          # 已有 .env 可跳过
php bin/install.php --admin=you@example.com --password=YourPassword123
php -S 127.0.0.1:8090 -t public public/index.php
```

浏览器打开 <http://127.0.0.1:8090>，用上面的邮箱与密码登录（管理员邮箱同样用邮箱登录）。

`.env` 中与 SQLite 相关的两行：

```ini
DB_DRIVER=sqlite
DB_NAME=tmp.sqlite
```

数据库文件生成在 `storage/tmp.sqlite`。想重来一遍：停掉服务，删除 `storage/tmp.sqlite*`，重新执行 `bin/install.php`。

> 仅本机调试建议如此；正式服请按下一节切到 MySQL。

---

## 三、生产部署（MySQL 8.0）

### 环境要求

- PHP **8.2** 及以上，扩展：`pdo_mysql`、`mbstring`、`json`、`curl`、`openssl`
- MySQL **8.0** 及以上
- Apache（`mod_rewrite`）或 Nginx，也可先用 PHP 内置服务器验证

### 步骤

1. Web 根目录指向 `public/`。
2. 复制并修改配置：

   ```bash
   cp .env.example .env
   ```

   ```ini
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://your-domain.com

   DB_DRIVER=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=daoyou
   DB_USER=daoyou
   DB_PASS=change-me
   ```

3. 建表并导入种子数据：

   ```bash
   php bin/install.php
   php bin/install.php --admin=you@example.com --password=YourPassword123
   ```

4. Apache 已自带 `public/.htaccess`；Nginx 参考：

   ```nginx
   server {
       listen 80;
       server_name example.com;
       root /path/to/daoyou-php/public;
       index index.php;

       location / {
           try_files $uri $uri/ /index.php?$query_string;
       }

       location ~ \.php$ {
           fastcgi_pass 127.0.0.1:9000;
           include fastcgi_params;
           fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
       }
   }
   ```

5. 静态资源带版本号（`/assets/app.js?v=4`），改前端后同步改 `public/index.html` 的 `?v=`，避免玩家浏览器吃旧缓存。

### Docker

```bash
docker compose up -d --build
docker compose exec app php bin/install.php --admin=you@example.com --password=YourPassword123
```

游戏默认 <http://localhost:8080>，MySQL 映射到宿主机 `3307`。

---

## 四、账号与发信

- **注册只支持邮箱**：填写邮箱 → 获取验证码 → 设置密码。用户名即邮箱，角色道号另行创建。
- 本项目**不内置任何发信账号或授权码**。需要真实发信时，在 `.env` 中自行配置 SMTP：

  ```ini
  MAIL_MODE=smtp
  SMTP_HOST=smtp.163.com
  SMTP_PORT=465
  SMTP_USER=your@163.com
  SMTP_PASS=your-authorization-code
  ```

  `SMTP_HOST` 留空时会按发信邮箱的域名推断（如 `smtp.163.com`）。除了 `.env`，也支持同名环境变量。
- 未配置 `SMTP_USER` / `SMTP_PASS`，或 `MAIL_MODE=log` 时，验证码只写入 `storage/mail.log`，本机测试可直接去日志取码。
- 投递失败会记 `[SMTP FAILED]` 到 `storage/mail.log`，接口返回 503，不会静默吞掉。
- `.env` 已在 `.gitignore` 中，请勿把真实邮箱与授权码提交到公开仓库。

---

## 五、定时任务

以下接口需 `Authorization: Bearer <CRON_SECRET>`。建议每 5 分钟跑一次 `bet-settle`，其余按注释频率：

| 接口 | 建议频率 | 作用 |
| --- | --- | --- |
| `/internal/cron/auction-expire` | 5 分钟 | 结算到期拍卖、退还流拍物品 |
| `/internal/cron/bet-settle` | 5 分钟 | 结算押注战、按池分红、发传闻 |
| `/internal/cron/market-refresh` | 1 小时 | 刷新黑市货架、下架过期寄售 |
| `/internal/cron/daily-reset` | 每日 0 点 | 重置塔次数 / 占卜 / 每日任务；丹药大赛开赛与评奖；云游商人刷新 |
| `/internal/cron/rank-rewards` | 每日 | 境界榜前十发灵石并寄邮件 |
| `/internal/cron/cleanup` | 每日 | 清理过期会话、验证码、下架商品、在线状态、空队伍、旧传闻 |

```cron
*/5 * * * * curl -s -H "Authorization: Bearer change-me-cron-secret" http://127.0.0.1:8080/internal/cron/bet-settle >/dev/null
0 0 * * *   curl -s -H "Authorization: Bearer change-me-cron-secret" http://127.0.0.1:8080/internal/cron/daily-reset >/dev/null
```

> 上线前务必修改 `.env` 中的 `CRON_SECRET`、`FEDERATION_KEY`、`APP_KEY`。

---

## 六、跨服切磋

两个站点互相在后台添加对方（站点名、地址、共享密钥），密钥需一致。

- 对外接口：`GET /internal/federation/info`、`POST /internal/federation/challenge`
- 鉴权：请求头 `X-DY-Timestamp`、`X-DY-Nonce`、`X-DY-Signature`
- 签名：`hash_hmac('sha256', timestamp + "\n" + nonce + "\n" + body, shared_key)`

---

## 七、AI 功能

```ini
AI_BASE_URL=https://api.deepseek.com
AI_API_KEY=sk-xxxx
AI_MODEL=deepseek-chat
```

未配置密钥时，AI 接口回退到内置文案模板，不影响游戏运行。

---

## 八、目录结构

```
daoyou-php/
├── app/
│   ├── Auth/Auth.php              会话与角色鉴权
│   ├── Core/                      配置、数据库（MySQL/SQLite）、异常、站点设置
│   ├── Controllers/
│   │   ├── Api/                   游戏 API 控制器
│   │   └── Admin/                 后台与定时任务
│   ├── Domain/                    数值与战斗引擎（修炼、属性、敌人、战斗）
│   ├── Http/                      路由、请求、响应
│   ├── Services/                  业务服务层（含 Stamina/Hunt/Story/Contest/Progression）
│   ├── Support/                   工具、邮件、SMTP 配置读取
│   └── bootstrap.php              启动引导（.env、自动加载、异常处理）
├── bin/install.php                建表 + 种子数据 + 管理员
├── bin/smoke_test.php             HTTP 冒烟测试（注册 → 创角 → 主要接口）
├── database/
│   ├── schema.sql                 60+ 张 dy_* 表
│   └── seed.sql                   功法 / 物品 / 丹方 / 器谱 / 宗门 / 主线 / 妖王 / 百晓
├── public/
│   ├── index.php                  路由入口
│   ├── .htaccess                  Apache 重写
│   ├── index.html                 单页应用外壳
│   └── assets/                    水墨风样式与脚本
├── Dockerfile
├── docker-compose.yml
└── .env.example
```

---

## 九、接口约定

- 前缀：`/api/*` 游戏 API，`/internal/*` 内部接口
- 鉴权：登录后返回 `token`，请求携带 `Authorization: Bearer <token>`
- 返回：统一 JSON；出错为 `{ "error": "原因" }`，状态码 400 / 401 / 403 / 404 / 500
- `/api/auth/me` 返回 `user`、`cultivator`、`stamina`；`cultivator` 为空表示尚未创建角色
- 创角：`POST /api/cultivator/create`；使用物品：`POST /api/cultivator/use-item`

---

## 十、与上游项目的差异

| 上游 | 本项目 |
| --- | --- |
| NestJS / Hono / Bun | PHP 8.2 单体应用 |
| PostgreSQL + Drizzle | MySQL 8.0 + PDO（本机可用 SQLite） |
| Redis / NATS | 数据库表与定时任务替代 |
| Better Auth | 自研邮箱验证码 + 会话令牌 |
| React SPA | 原生 JS 单页应用（hash 路由） |
| 多包 monorepo | 单一目录、无构建步骤 |

数值与文案沿用上游的通用修仙设定：九境四阶、八系元素、八档品质，克制关系为金克木、木克土、土克水、水克火、火克金、风克雷、雷克冰、冰克风。

---

## 十一、开源与许可

本项目以 **GNU Affero General Public License v3.0（AGPL-3.0）** 开源，全文见根目录 [LICENSE](LICENSE)，源码仓库：<https://github.com/1522463898/yumo-xiudao-xz>。

- 你可以自由使用、修改、分发本项目，包括商用；
- 分发修改版时必须以同一许可证开放源代码；
- **通过网络向用户提供服务也视为分发**：若你把本游戏部署为公开站点，需要向使用者提供对应源码（例如在页脚放置源码仓库链接）。

Copyright (C) 2026 域魔修道·XZ contributors

> 本项目为学习与演示用途，代码全部重写，未包含上游项目的源代码；界面为原创水墨风格实现，不使用上游素材。
> 仓库不包含任何真实的邮箱账号、SMTP 授权码或生产密钥；部署前请自行配置 `.env` 并修改所有默认密钥。
