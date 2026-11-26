SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------
-- Table structure for login_info
-- ----------------------------
DROP TABLE IF EXISTS `login_info`;
CREATE TABLE `login_info`  (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `member_id` bigint NULL DEFAULT NULL,
  `member_name` varchar(255) NULL DEFAULT NULL,
  `ip` varchar(255) NULL DEFAULT NULL,
  `date` date NULL DEFAULT NULL,
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_date_member_ip`(`date`, `member_id`, `ip`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci COMMENT = '登录记录表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for send_email_info
-- ----------------------------
DROP TABLE IF EXISTS `send_email_info`;
CREATE TABLE `send_email_info`  (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `ip` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci COMMENT = '发送邮箱记录表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for member
-- ----------------------------
DROP TABLE IF EXISTS `member`;
CREATE TABLE `member`  (
  `member_id` bigint NOT NULL AUTO_INCREMENT COMMENT '会员id',
  `member_name` varchar(65) NOT NULL COMMENT '会员名',
  `password` varchar(255) NOT NULL COMMENT '密码',
  `points` decimal(12, 2) NOT NULL DEFAULT 0.00 COMMENT '积分余额，保量两位小数',
  `version` int UNSIGNED NOT NULL DEFAULT 0 COMMENT '版本号，默认0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`member_id`),
  UNIQUE INDEX `member_name_index`(`member_name`) COMMENT '会员名索引'
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci COMMENT = '会员表' ROW_FORMAT = DYNAMIC;

-- ----------------------------
-- Table structure for member_order_master
-- ----------------------------
DROP TABLE IF EXISTS `member_order_master`;
CREATE TABLE `member_order_master`  (
  `order_master_id` bigint NOT NULL AUTO_INCREMENT COMMENT '会员积分订单主id',
  `order_no` varchar(64) NOT NULL COMMENT '积分订单编号',
  `member_id` bigint NOT NULL COMMENT '会员id',
  `payment_status` tinyint NOT NULL COMMENT '订单支付状态：0无需支付，1待支付，2已支付完成，3支付失败，4支付超时',
  `stripe_checkout_id` varchar(255) NULL DEFAULT NULL COMMENT 'stripe会话id',
  `stripe_checkout_url` varchar(2048) NULL DEFAULT NULL COMMENT 'stripe会话地址',
  `payment_intent_id` varchar(255) NULL DEFAULT NULL COMMENT 'stripe支付id',
  `paid_at` datetime NULL COMMENT 'stripe支付完成时间',
  `flag` tinyint NOT NULL COMMENT '新增或者减少：0为减少，1为新增',
  `change_points` decimal(12, 2) NOT NULL COMMENT '变动积分（恒为正数，方向由flag决定）',
  `price` decimal(12, 2) NOT NULL COMMENT '支付金额（USD）',
  `version` int UNSIGNED NOT NULL DEFAULT 0 COMMENT '版本号，默认0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  `deleted_at` datetime NULL DEFAULT NULL COMMENT '删除时间',
  PRIMARY KEY (`order_master_id`),
  UNIQUE INDEX `order_no_index`(`order_no`) COMMENT '订单编号索引',
  INDEX `list_index`(`member_id`, `created_at` DESC) COMMENT '订单列表索引'
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci COMMENT = '会员积分订单主表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for member_order_details
-- ----------------------------
DROP TABLE IF EXISTS `member_order_details`;
CREATE TABLE `member_order_details`  (
  `order_details_id` bigint NOT NULL AUTO_INCREMENT COMMENT '会员积分订单详情id',
  `order_master_id` bigint NOT NULL COMMENT '会员积分订单主id',
  `member_id` bigint NOT NULL COMMENT '会员id',
  `status` tinyint NOT NULL DEFAULT 0 COMMENT '积分状态：0未激活，1激活，2已消耗完，3已过期',
  `change_points` decimal(12, 2) NOT NULL COMMENT '变动积分',
  `version` int UNSIGNED NOT NULL DEFAULT 0 COMMENT '版本号，默认0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`order_details_id`),
  INDEX `order_master_id_index`(`order_master_id`) COMMENT '积分订单主表id索引',
  INDEX `fifo_select_index`(`member_id`, `status`) COMMENT '查询索引'
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci COMMENT = '会员积分订单详情表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for stripe_json
-- ----------------------------
DROP TABLE IF EXISTS `stripe_json`;
CREATE TABLE `stripe_json`  (
  `stripe_json_id` bigint NOT NULL AUTO_INCREMENT COMMENT 'stripe返回的json表id',
  `order_no` varchar(64) NOT NULL COMMENT '会员积分订单编号',
  `checkout_session_json` json NULL DEFAULT NULL COMMENT '会话返回json',
  `payment_intent_json` json NULL DEFAULT NULL COMMENT '回调接口支付成功返回json',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`stripe_json_id`),
  UNIQUE INDEX `order_no_index`(`order_no`) COMMENT '会员积分订单编号索引'
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci COMMENT = 'stripe返回的json数据记录表' ROW_FORMAT = DYNAMIC;

SET FOREIGN_KEY_CHECKS = 1;
