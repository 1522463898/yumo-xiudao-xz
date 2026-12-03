-- =============================================================
-- 域魔修道·XZ · PHP 版  MySQL 8.0 数据库结构
-- 由三个上游项目（Daoyou-master / daoyou-master2 / Daoyou-Yanji）
-- 的 PostgreSQL + Drizzle 结构合并、改写而来。
-- =============================================================
SET NAMES utf8mb4;
SET time_zone = '+08:00';

-- -------------------------------------------------------------
-- 账号与认证
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_email_codes`;
DROP TABLE IF EXISTS `dy_sessions`;
DROP TABLE IF EXISTS `dy_users`;

CREATE TABLE `dy_users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `nickname` VARCHAR(60) NOT NULL DEFAULT '',
  `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
  `email_verified_at` DATETIME NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active / banned',
  `last_login_at` DATETIME NULL,
  `last_login_ip` VARCHAR(64) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='账号';

CREATE TABLE `dy_sessions` (
  `token` CHAR(64) NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `ip` VARCHAR(64) NOT NULL DEFAULT '',
  `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`token`),
  KEY `idx_sessions_user` (`user_id`),
  KEY `idx_sessions_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='登录会话';

CREATE TABLE `dy_email_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(190) NOT NULL,
  `code` VARCHAR(12) NOT NULL,
  `purpose` VARCHAR(20) NOT NULL COMMENT 'register / reset',
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_codes_email` (`email`, `purpose`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='邮箱验证码';

-- -------------------------------------------------------------
-- 修士（角色）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_cultivators`;
CREATE TABLE `dy_cultivators` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(40) NOT NULL,
  `gender` VARCHAR(10) NOT NULL DEFAULT '男',
  `title` VARCHAR(60) NOT NULL DEFAULT '' COMMENT '道号',
  `realm` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '境界索引 0-8',
  `stage` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '阶段 0-3',
  `exp` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `age` INT UNSIGNED NOT NULL DEFAULT 16,
  `hp` INT NOT NULL DEFAULT 100,
  `qi` INT NOT NULL DEFAULT 50,
  `spirit_stones` BIGINT NOT NULL DEFAULT 500,
  `strength` INT NOT NULL DEFAULT 10 COMMENT '力量',
  `physique` INT NOT NULL DEFAULT 10 COMMENT '体魄',
  `agility` INT NOT NULL DEFAULT 10 COMMENT '身法',
  `spirit` INT NOT NULL DEFAULT 10 COMMENT '灵力',
  `sense` INT NOT NULL DEFAULT 10 COMMENT '神识',
  `luck` INT NOT NULL DEFAULT 10 COMMENT '气运',
  `free_points` INT NOT NULL DEFAULT 0,
  `spirit_root` VARCHAR(8) NOT NULL DEFAULT '金' COMMENT '灵根',
  `fate_code` VARCHAR(40) NOT NULL DEFAULT '' COMMENT '命格',
  `fate_name` VARCHAR(60) NOT NULL DEFAULT '',
  `technique_id` BIGINT UNSIGNED NULL COMMENT '主修功法',
  `technique_level` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `sect_id` BIGINT UNSIGNED NULL,
  `sect_rank` VARCHAR(20) NOT NULL DEFAULT '',
  `sect_contribution` BIGINT NOT NULL DEFAULT 0,
  `reputation` INT NOT NULL DEFAULT 0 COMMENT '声望',
  `tower_floor` INT UNSIGNED NOT NULL DEFAULT 0,
  `tower_best` INT UNSIGNED NOT NULL DEFAULT 0,
  `tower_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `battles` INT UNSIGNED NOT NULL DEFAULT 0,
  `wins` INT UNSIGNED NOT NULL DEFAULT 0,
  `insight` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '顿悟点',
  `divination_date` DATE NULL,
  `divination_code` VARCHAR(20) NOT NULL DEFAULT '',
  `retreat_started_at` DATETIME NULL,
  `retreat_until` DATETIME NULL,
  `retreat_hours` INT UNSIGNED NOT NULL DEFAULT 0,
  `retreat_base_exp` BIGINT NOT NULL DEFAULT 0,
  `daily_task_reset` DATE NULL,
  `stamina` SMALLINT UNSIGNED NOT NULL DEFAULT 240 COMMENT '气力（上游 Qi，上限 240）',
  `stamina_at` DATETIME NULL COMMENT '气力最后结算时间',
  `body_skin` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '炼体·皮肤',
  `body_bone` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '炼体·筋骨',
  `body_organ` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '炼体·脏腑',
  `body_blood` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '炼体·气血',
  `body_spirit` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '炼体·元神',
  `body_exp` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '炼体进度',
  `story_chapter` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '主线章节进度',
  `hunt_attacks` TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT '今日围猎剩余次数',
  `ai_background` TEXT NULL COMMENT 'AI 生成的角色背景',
  `extra` JSON NULL COMMENT '扩展字段',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_active_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cultivators_user` (`user_id`),
  KEY `idx_cultivators_rank` (`realm`, `stage`, `exp`),
  KEY `idx_cultivators_sect` (`sect_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='修士';

-- -------------------------------------------------------------
-- 物品库 / 背包 / 技能 / 功法
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_items`;
CREATE TABLE `dy_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(60) NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `type` VARCHAR(20) NOT NULL COMMENT 'weapon/armor/accessory/pill/material/manual/talisman/seed/beast',
  `subtype` VARCHAR(30) NOT NULL DEFAULT '',
  `quality` VARCHAR(10) NOT NULL DEFAULT '凡品',
  `level_req` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `base_price` BIGINT NOT NULL DEFAULT 0,
  `element` VARCHAR(8) NOT NULL DEFAULT '',
  `stackable` TINYINT(1) NOT NULL DEFAULT 1,
  `props` JSON NULL COMMENT '属性加成',
  `effect` VARCHAR(40) NOT NULL DEFAULT '' COMMENT '使用效果标识',
  `effect_value` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `description` VARCHAR(500) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_items_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='物品库';

DROP TABLE IF EXISTS `dy_inventory`;
CREATE TABLE `dy_inventory` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `slot` VARCHAR(20) NOT NULL DEFAULT '' COMMENT '已装备部位：weapon/armor/accessory',
  `props` JSON NULL COMMENT '洗练/锻造出的随机词条',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_inv_cultivator` (`cultivator_id`),
  KEY `idx_inv_item` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='背包';

DROP TABLE IF EXISTS `dy_skills`;
CREATE TABLE `dy_skills` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `element` VARCHAR(8) NOT NULL DEFAULT '',
  `quality` VARCHAR(10) NOT NULL DEFAULT '凡品',
  `kind` VARCHAR(20) NOT NULL DEFAULT 'attack' COMMENT 'attack/heal/buff/debuff',
  `power` DECIMAL(6,2) NOT NULL DEFAULT 1.00,
  `cost` INT UNSIGNED NOT NULL DEFAULT 5,
  `cooldown` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `effect` VARCHAR(40) NOT NULL DEFAULT '',
  `effect_value` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `source` VARCHAR(40) NOT NULL DEFAULT 'init',
  `description` VARCHAR(300) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_skills_cultivator` (`cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='神通';

DROP TABLE IF EXISTS `dy_techniques`;
CREATE TABLE `dy_techniques` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `element` VARCHAR(8) NOT NULL,
  `quality` VARCHAR(10) NOT NULL DEFAULT '凡品',
  `exp_bonus` DECIMAL(6,3) NOT NULL DEFAULT 0.10 COMMENT '修炼速度加成',
  `stat_bonus` JSON NULL,
  `level_req` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `price` BIGINT NOT NULL DEFAULT 0,
  `description` VARCHAR(500) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='功法';

DROP TABLE IF EXISTS `dy_cultivation_logs`;
CREATE TABLE `dy_cultivation_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `action` VARCHAR(20) NOT NULL,
  `exp_gained` BIGINT NOT NULL DEFAULT 0,
  `detail` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cultlog_cultivator` (`cultivator_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='修炼记录';

-- -------------------------------------------------------------
-- 炼丹 / 炼器
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_formulas`;
CREATE TABLE `dy_formulas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `family` VARCHAR(30) NOT NULL DEFAULT '丹药',
  `materials` JSON NOT NULL COMMENT '[{"item_id":17,"quantity":3}]',
  `output_item_id` BIGINT UNSIGNED NOT NULL,
  `output_min` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `output_max` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `stone_cost` BIGINT NOT NULL DEFAULT 0,
  `mastery_req` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `base_success` DECIMAL(5,3) NOT NULL DEFAULT 0.800,
  `exp_reward` INT UNSIGNED NOT NULL DEFAULT 0,
  `description` VARCHAR(300) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='丹方';

DROP TABLE IF EXISTS `dy_blueprints`;
CREATE TABLE `dy_blueprints` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `materials` JSON NOT NULL,
  `output_item_id` BIGINT UNSIGNED NOT NULL,
  `stone_cost` BIGINT NOT NULL DEFAULT 0,
  `mastery_req` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `base_success` DECIMAL(5,3) NOT NULL DEFAULT 0.750,
  `exp_reward` INT UNSIGNED NOT NULL DEFAULT 0,
  `description` VARCHAR(300) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='器谱';

DROP TABLE IF EXISTS `dy_craft_mastery`;
CREATE TABLE `dy_craft_mastery` (
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `craft` VARCHAR(20) NOT NULL COMMENT 'alchemy / forge',
  `level` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `exp` INT UNSIGNED NOT NULL DEFAULT 0,
  `success_count` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`cultivator_id`, `craft`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='炼制熟练度';

-- -------------------------------------------------------------
-- 坊市 / 拍卖 / 黑市 / 声望商店
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_market_listings`;
CREATE TABLE `dy_market_listings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `seller_id` BIGINT UNSIGNED NOT NULL,
  `seller_name` VARCHAR(40) NOT NULL,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `unit_price` BIGINT NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active/sold/cancelled/expired',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_market_status` (`status`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='坊市寄售';

DROP TABLE IF EXISTS `dy_auction_listings`;
CREATE TABLE `dy_auction_listings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `seller_id` BIGINT UNSIGNED NOT NULL,
  `seller_name` VARCHAR(40) NOT NULL,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `start_price` BIGINT NOT NULL,
  `buyout_price` BIGINT NOT NULL DEFAULT 0,
  `current_price` BIGINT NOT NULL DEFAULT 0,
  `highest_bidder_id` BIGINT UNSIGNED NULL,
  `highest_bidder_name` VARCHAR(40) NOT NULL DEFAULT '',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `settled_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_auction_status` (`status`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='拍卖行';

DROP TABLE IF EXISTS `dy_auction_bids`;
CREATE TABLE `dy_auction_bids` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `auction_id` BIGINT UNSIGNED NOT NULL,
  `bidder_id` BIGINT UNSIGNED NOT NULL,
  `bidder_name` VARCHAR(40) NOT NULL,
  `amount` BIGINT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bids_auction` (`auction_id`, `amount`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='拍卖出价';

DROP TABLE IF EXISTS `dy_black_market`;
CREATE TABLE `dy_black_market` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `price` BIGINT NOT NULL,
  `seller_alias` VARCHAR(60) NOT NULL DEFAULT '无名散修',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_black_status` (`status`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='暗巷黑市';

DROP TABLE IF EXISTS `dy_reputation_shop`;
CREATE TABLE `dy_reputation_shop` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `cost` INT UNSIGNED NOT NULL,
  `stock` INT NOT NULL DEFAULT -1 COMMENT '-1 为不限量',
  `reset` VARCHAR(20) NOT NULL DEFAULT 'never',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='声望商店';

-- -------------------------------------------------------------
-- 宗门
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_sects`;
CREATE TABLE `dy_sects` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `element` VARCHAR(8) NOT NULL DEFAULT '',
  `doctrine` VARCHAR(200) NOT NULL DEFAULT '',
  `level_req` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `exp_bonus` DECIMAL(6,3) NOT NULL DEFAULT 0.050,
  `contribution_bonus` DECIMAL(6,3) NOT NULL DEFAULT 0,
  `description` VARCHAR(500) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='宗门';

DROP TABLE IF EXISTS `dy_sect_tasks`;
CREATE TABLE `dy_sect_tasks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sect_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(80) NOT NULL,
  `type` VARCHAR(30) NOT NULL COMMENT 'battle/exp/alchemy/forge/tower',
  `target` INT UNSIGNED NOT NULL DEFAULT 1,
  `reward_exp` BIGINT NOT NULL DEFAULT 0,
  `reward_contribution` INT NOT NULL DEFAULT 0,
  `reward_stones` BIGINT NOT NULL DEFAULT 0,
  `description` VARCHAR(300) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_secttasks_sect` (`sect_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='宗门任务';

DROP TABLE IF EXISTS `dy_sect_shop`;
CREATE TABLE `dy_sect_shop` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sect_id` BIGINT UNSIGNED NOT NULL,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `cost` INT UNSIGNED NOT NULL COMMENT '贡献点',
  `stock` INT NOT NULL DEFAULT -1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='宗门商店';

DROP TABLE IF EXISTS `dy_sect_task_progress`;
CREATE TABLE `dy_sect_task_progress` (
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `task_id` BIGINT UNSIGNED NOT NULL,
  `progress` INT UNSIGNED NOT NULL DEFAULT 0,
  `claimed_at` DATETIME NULL,
  `reset_date` DATE NULL,
  PRIMARY KEY (`cultivator_id`, `task_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='宗门任务进度';

-- -------------------------------------------------------------
-- 镇妖塔 / 秘境（衍极界）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_tower_runs`;
CREATE TABLE `dy_tower_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `floor` INT UNSIGNED NOT NULL,
  `victory` TINYINT(1) NOT NULL DEFAULT 0,
  `rewards` JSON NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_towerruns_cultivator` (`cultivator_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='镇妖塔挑战记录';

DROP TABLE IF EXISTS `dy_secret_realms`;
CREATE TABLE `dy_secret_realms` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `level_req` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `guards` JSON NOT NULL COMMENT '守卫配置数组',
  `boss` JSON NOT NULL COMMENT '首领配置',
  `rewards` JSON NOT NULL COMMENT '通关奖励配置',
  `cooldown_hours` INT UNSIGNED NOT NULL DEFAULT 24,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `description` VARCHAR(500) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_secret_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='天灵秘境等秘境配置';

DROP TABLE IF EXISTS `dy_secret_realm_runs`;
CREATE TABLE `dy_secret_realm_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `realm_id` BIGINT UNSIGNED NOT NULL,
  `progress` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '已击败守卫数',
  `status` VARCHAR(20) NOT NULL DEFAULT 'running',
  `rewards` JSON NULL,
  `expires_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_secretruns_cultivator` (`cultivator_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='秘境进度';

-- -------------------------------------------------------------
-- 战斗
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_battles`;
CREATE TABLE `dy_battles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `attacker_id` BIGINT UNSIGNED NOT NULL,
  `defender_id` BIGINT UNSIGNED NULL,
  `attacker_name` VARCHAR(40) NOT NULL,
  `defender_name` VARCHAR(60) NOT NULL,
  `type` VARCHAR(30) NOT NULL DEFAULT 'pve' COMMENT 'pve/arena/tower/secret/sect/federation',
  `winner_id` BIGINT UNSIGNED NULL,
  `result` JSON NOT NULL,
  `report` MEDIUMTEXT NULL,
  `seed` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_battles_attacker` (`attacker_id`, `created_at`),
  KEY `idx_battles_type` (`type`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='战报';

-- -------------------------------------------------------------
-- 社交：聊天 / 邮件 / 好友 / 师徒 / 日志
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_chat_messages`;
CREATE TABLE `dy_chat_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `channel` VARCHAR(20) NOT NULL DEFAULT 'world' COMMENT 'world/sect/system',
  `sender_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `sender_name` VARCHAR(40) NOT NULL DEFAULT '',
  `content` VARCHAR(500) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_chat_channel` (`channel`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='聊天';

DROP TABLE IF EXISTS `dy_mails`;
CREATE TABLE `dy_mails` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sender_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 为系统',
  `receiver_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(120) NOT NULL,
  `content` TEXT NOT NULL,
  `attachments` JSON NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mails_receiver` (`receiver_id`, `is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='邮件';

DROP TABLE IF EXISTS `dy_friends`;
CREATE TABLE `dy_friends` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `friend_id` BIGINT UNSIGNED NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_friends` (`user_id`, `friend_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='好友';

DROP TABLE IF EXISTS `dy_mentorships`;
CREATE TABLE `dy_mentorships` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `mentor_id` BIGINT UNSIGNED NOT NULL,
  `apprentice_id` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_mentor_apprentice` (`mentor_id`, `apprentice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='师徒';

DROP TABLE IF EXISTS `dy_journals`;
CREATE TABLE `dy_journals` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(120) NOT NULL,
  `content` TEXT NOT NULL,
  `is_public` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_journals_cultivator` (`cultivator_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='修行日志';

-- -------------------------------------------------------------
-- 成就 / 每日任务 / 占卜 / 兑换码 / 功德
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_achievements`;
CREATE TABLE `dy_achievements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `description` VARCHAR(300) NOT NULL DEFAULT '',
  `condition` JSON NOT NULL,
  `reward_stones` BIGINT NOT NULL DEFAULT 0,
  `reward_reputation` INT NOT NULL DEFAULT 0,
  `reward_item_id` BIGINT UNSIGNED NULL,
  `reward_item_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ach_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='成就';

DROP TABLE IF EXISTS `dy_achievement_progress`;
CREATE TABLE `dy_achievement_progress` (
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `achievement_id` BIGINT UNSIGNED NOT NULL,
  `progress` INT NOT NULL DEFAULT 0,
  `claimed_at` DATETIME NULL,
  PRIMARY KEY (`cultivator_id`, `achievement_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='成就进度';

DROP TABLE IF EXISTS `dy_daily_tasks`;
CREATE TABLE `dy_daily_tasks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `title` VARCHAR(80) NOT NULL,
  `type` VARCHAR(30) NOT NULL,
  `target` INT UNSIGNED NOT NULL DEFAULT 1,
  `reward_exp` BIGINT NOT NULL DEFAULT 0,
  `reward_stones` BIGINT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_daily_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='每日任务定义';

DROP TABLE IF EXISTS `dy_daily_progress`;
CREATE TABLE `dy_daily_progress` (
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `task_id` BIGINT UNSIGNED NOT NULL,
  `progress` INT UNSIGNED NOT NULL DEFAULT 0,
  `claimed_at` DATETIME NULL,
  `reset_date` DATE NULL,
  PRIMARY KEY (`cultivator_id`, `task_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='每日任务进度';

DROP TABLE IF EXISTS `dy_divinations`;
CREATE TABLE `dy_divinations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `divination_date` DATE NOT NULL,
  `code` VARCHAR(20) NOT NULL,
  `name` VARCHAR(40) NOT NULL,
  `text` VARCHAR(300) NOT NULL DEFAULT '',
  `effects` JSON NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_divination` (`cultivator_id`, `divination_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='每日占卜';

DROP TABLE IF EXISTS `dy_redeem_codes`;
CREATE TABLE `dy_redeem_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(64) NOT NULL,
  `rewards` JSON NOT NULL,
  `max_uses` INT NOT NULL DEFAULT 1,
  `used_count` INT NOT NULL DEFAULT 0,
  `expires_at` DATETIME NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_redeem_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='兑换码';

DROP TABLE IF EXISTS `dy_redeem_records`;
CREATE TABLE `dy_redeem_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code_id` BIGINT UNSIGNED NOT NULL,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_redeem_once` (`code_id`, `cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='兑换记录';

DROP TABLE IF EXISTS `dy_sponsors`;
CREATE TABLE `dy_sponsors` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `message` VARCHAR(200) NOT NULL DEFAULT '',
  `visible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='功德簿';

-- -------------------------------------------------------------
-- 灵田 / 灵兽
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_spirit_fields`;
CREATE TABLE `dy_spirit_fields` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `plot` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `seed_item_id` BIGINT UNSIGNED NULL,
  `planted_at` DATETIME NULL,
  `ready_at` DATETIME NULL,
  `crop` VARCHAR(60) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_field_plot` (`cultivator_id`, `plot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='灵田';

DROP TABLE IF EXISTS `dy_beasts`;
CREATE TABLE `dy_beasts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `element` VARCHAR(8) NOT NULL DEFAULT '',
  `level` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `attack_bonus` INT NOT NULL DEFAULT 0,
  `hp_bonus` INT NOT NULL DEFAULT 0,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `captured_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_beasts_cultivator` (`cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='灵兽';

-- -------------------------------------------------------------
-- 跨服（衍极界 federation）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_federation_peers`;
CREATE TABLE `dy_federation_peers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `base_url` VARCHAR(255) NOT NULL,
  `shared_key` VARCHAR(128) NOT NULL,
  `public_key` VARCHAR(128) NOT NULL DEFAULT '',
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `trusted` TINYINT(1) NOT NULL DEFAULT 0,
  `last_sync_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='跨服互信站点';

DROP TABLE IF EXISTS `dy_federation_challenges`;
CREATE TABLE `dy_federation_challenges` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `peer_id` BIGINT UNSIGNED NOT NULL,
  `direction` VARCHAR(10) NOT NULL DEFAULT 'out' COMMENT 'in/out',
  `challenger_name` VARCHAR(40) NOT NULL,
  `defender_name` VARCHAR(40) NOT NULL,
  `challenger_snapshot` JSON NOT NULL,
  `defender_snapshot` JSON NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
  `result` JSON NULL,
  `battle_id` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fed_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='跨服切磋';

-- -------------------------------------------------------------
-- AI 调用 / 系统设置 / 公告 / 反馈
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_ai_logs`;
CREATE TABLE `dy_ai_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `purpose` VARCHAR(40) NOT NULL,
  `model` VARCHAR(60) NOT NULL DEFAULT '',
  `prompt_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
  `completion_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
  `success` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ailogs_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI 用量';

DROP TABLE IF EXISTS `dy_settings`;
CREATE TABLE `dy_settings` (
  `key` VARCHAR(120) NOT NULL,
  `value` TEXT NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='站点设置';

DROP TABLE IF EXISTS `dy_announcements`;
CREATE TABLE `dy_announcements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(120) NOT NULL,
  `content` TEXT NOT NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='公告';

DROP TABLE IF EXISTS `dy_feedbacks`;
CREATE TABLE `dy_feedbacks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `content` VARCHAR(1000) NOT NULL,
  `contact` VARCHAR(120) NOT NULL DEFAULT '',
  `status` VARCHAR(20) NOT NULL DEFAULT 'open',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='反馈';

-- =============================================================
-- 以下为第二期补齐：对照三个上游项目并集新增的模块
-- =============================================================

-- -------------------------------------------------------------
-- 围猎（hunts）：全服共讨妖王，按伤害结算
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_hunt_bosses`;
CREATE TABLE `dy_hunt_bosses` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `element` VARCHAR(8) NOT NULL DEFAULT '',
  `level` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `hp_max` BIGINT UNSIGNED NOT NULL DEFAULT 1000000,
  `hp` BIGINT UNSIGNED NOT NULL DEFAULT 1000000,
  `hint` VARCHAR(300) NOT NULL DEFAULT '',
  `rewards` JSON NOT NULL COMMENT '{"stones":1000,"contribution":50,"items":[[21,1]]}',
  `starts_at` DATETIME NULL,
  `ends_at` DATETIME NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_hunt_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='围猎妖王';

DROP TABLE IF EXISTS `dy_hunt_hits`;
CREATE TABLE `dy_hunt_hits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `boss_id` BIGINT UNSIGNED NOT NULL,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `damage` INT UNSIGNED NOT NULL DEFAULT 0,
  `party_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_hunt_hits_boss` (`boss_id`, `cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='围猎伤害记录';

DROP TABLE IF EXISTS `dy_hunt_rewards`;
CREATE TABLE `dy_hunt_rewards` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `boss_id` BIGINT UNSIGNED NOT NULL,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `damage` INT UNSIGNED NOT NULL DEFAULT 0,
  `rewards` JSON NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_hunt_reward` (`boss_id`, `cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='围猎结算';

-- -------------------------------------------------------------
-- 魔潮入侵（invasion）：全服波次活动
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_invasions`;
CREATE TABLE `dy_invasions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `wave` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `wave_goal` INT UNSIGNED NOT NULL DEFAULT 200 COMMENT '本波需要击杀的魔物数',
  `wave_kills` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_kills` INT UNSIGNED NOT NULL DEFAULT 0,
  `ends_at` DATETIME NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active / ended',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_invasion_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='魔潮入侵';

DROP TABLE IF EXISTS `dy_invasion_contrib`;
CREATE TABLE `dy_invasion_contrib` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invasion_id` BIGINT UNSIGNED NOT NULL,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `kills` INT UNSIGNED NOT NULL DEFAULT 0,
  `contribution` INT UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_invasion_contrib` (`invasion_id`, `cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='入侵贡献';

-- -------------------------------------------------------------
-- 组队（parties）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_parties`;
CREATE TABLE `dy_parties` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `leader_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(40) NOT NULL DEFAULT '',
  `purpose` VARCHAR(20) NOT NULL DEFAULT 'hunt' COMMENT 'hunt / dungeon / invasion',
  `max_members` TINYINT UNSIGNED NOT NULL DEFAULT 4,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='队伍';

DROP TABLE IF EXISTS `dy_party_members`;
CREATE TABLE `dy_party_members` (
  `party_id` BIGINT UNSIGNED NOT NULL,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `joined_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`party_id`, `cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='队伍成员';

-- -------------------------------------------------------------
-- 主线剧情（story）与世界传闻（rumors）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_story_chapters`;
CREATE TABLE `dy_story_chapters` (
  `id` TINYINT UNSIGNED NOT NULL,
  `title` VARCHAR(60) NOT NULL,
  `act` VARCHAR(30) NOT NULL DEFAULT '',
  `area` VARCHAR(40) NOT NULL DEFAULT '',
  `realm_req` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `level_req` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `objective` VARCHAR(40) NOT NULL DEFAULT '' COMMENT '完成条件类型',
  `target` INT UNSIGNED NOT NULL DEFAULT 1,
  `enemy_level` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '>0 表示需打赢一场剧情战',
  `enemy_name` VARCHAR(40) NOT NULL DEFAULT '',
  `text` TEXT NOT NULL,
  `reward_exp` INT UNSIGNED NOT NULL DEFAULT 0,
  `reward_stones` INT UNSIGNED NOT NULL DEFAULT 0,
  `reward_items` JSON NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='主线章节';

DROP TABLE IF EXISTS `dy_story_progress`;
CREATE TABLE `dy_story_progress` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `chapter_id` TINYINT UNSIGNED NOT NULL,
  `progress` INT UNSIGNED NOT NULL DEFAULT 0,
  `completed_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_story_progress` (`cultivator_id`, `chapter_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='主线进度';

DROP TABLE IF EXISTS `dy_rumors`;
CREATE TABLE `dy_rumors` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kind` VARCHAR(20) NOT NULL DEFAULT 'world',
  `content` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rumors_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='世界传闻';

-- -------------------------------------------------------------
-- 材料图鉴（material library）与百晓（baixiao 词条）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_material_library`;
CREATE TABLE `dy_material_library` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `count` INT UNSIGNED NOT NULL DEFAULT 0,
  `identified` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否已鉴定详情',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_material_lib` (`cultivator_id`, `item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='材料图鉴';

DROP TABLE IF EXISTS `dy_baixiao_entries`;
CREATE TABLE `dy_baixiao_entries` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category` VARCHAR(20) NOT NULL COMMENT 'item / sect / beast / enemy / place / term',
  `title` VARCHAR(60) NOT NULL,
  `summary` VARCHAR(300) NOT NULL DEFAULT '',
  `content` TEXT NOT NULL,
  `ref_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_baixiao_cat` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='百晓词条';

-- -------------------------------------------------------------
-- 丹药大赛（alchemy contest）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_alchemy_contests`;
CREATE TABLE `dy_alchemy_contests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(60) NOT NULL,
  `formula_id` BIGINT UNSIGNED NOT NULL,
  `contest_date` DATE NOT NULL,
  `reward_first` JSON NULL,
  `reward_top` JSON NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'open' COMMENT 'open / judged',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_contest_date` (`contest_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='丹药大赛';

DROP TABLE IF EXISTS `dy_alchemy_contest_entries`;
CREATE TABLE `dy_alchemy_contest_entries` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `contest_id` BIGINT UNSIGNED NOT NULL,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `quality` VARCHAR(10) NOT NULL,
  `score` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_contest_entry` (`contest_id`, `cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='大赛作品';

-- -------------------------------------------------------------
-- 云游商人（wanderer）与区域传送（transfer）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_wanderer_goods`;
CREATE TABLE `dy_wanderer_goods` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `price` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `stock` INT UNSIGNED NOT NULL DEFAULT 1,
  `refresh_key` DATE NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_wanderer_key` (`refresh_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='云游商人货架';

-- -------------------------------------------------------------
-- 押注战（bet battle）：围观两名道友切磋并下注
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_bet_battles`;
CREATE TABLE `dy_bet_battles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `red_id` BIGINT UNSIGNED NOT NULL,
  `blue_id` BIGINT UNSIGNED NOT NULL,
  `red_name` VARCHAR(40) NOT NULL,
  `blue_name` VARCHAR(40) NOT NULL,
  `winner_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `result` JSON NULL,
  `settled` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='押注战局';

DROP TABLE IF EXISTS `dy_bet_bets`;
CREATE TABLE `dy_bet_bets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `battle_id` BIGINT UNSIGNED NOT NULL,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `side` VARCHAR(10) NOT NULL COMMENT 'red / blue',
  `amount` INT UNSIGNED NOT NULL DEFAULT 1,
  `payout` INT UNSIGNED NOT NULL DEFAULT 0,
  `settled` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bet_once` (`battle_id`, `cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='押注';

-- -------------------------------------------------------------
-- 顿悟 / 功法抽取 / 铭刻 记录
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `dy_enlightenments`;
CREATE TABLE `dy_enlightenments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `insight_cost` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `quality` VARCHAR(10) NOT NULL,
  `skill_name` VARCHAR(60) NOT NULL DEFAULT '',
  `stat` VARCHAR(20) NOT NULL DEFAULT '',
  `amount` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_enlight_cid` (`cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='顿悟记录';

DROP TABLE IF EXISTS `dy_inscriptions`;
CREATE TABLE `dy_inscriptions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `inventory_id` BIGINT UNSIGNED NOT NULL,
  `prop` VARCHAR(20) NOT NULL,
  `value` DECIMAL(8,3) NOT NULL,
  `shares` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_inscribe_cid` (`cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='铭刻记录';

DROP TABLE IF EXISTS `dy_presence`;
CREATE TABLE `dy_presence` (
  `cultivator_id` BIGINT UNSIGNED NOT NULL,
  `area` VARCHAR(20) NOT NULL DEFAULT '',
  `scene` VARCHAR(40) NOT NULL DEFAULT '',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`cultivator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='在线动态';
