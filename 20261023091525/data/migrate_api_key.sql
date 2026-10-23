PRAGMA foreign_keys = off;
BEGIN TRANSACTION;

-- API密钥表：一组accessKey/secret对应一个后台用户及其可操作区域
CREATE TABLE IF NOT EXISTS "ay_api_key" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
  "name" TEXT(50) NOT NULL,
  "access_key" TEXT(64) NOT NULL,
  "secret" TEXT(64) NOT NULL,
  "secret_hash" TEXT(64) NOT NULL,
  "secret_salt" TEXT(16) NOT NULL,
  "user_id" INTEGER NOT NULL DEFAULT 0,
  "acodes" TEXT(255) NOT NULL DEFAULT '',
  "status" TEXT(1) NOT NULL DEFAULT '1',
  "expire_time" TEXT(30) NOT NULL DEFAULT '',
  "remark" TEXT(255) NOT NULL DEFAULT '',
  "last_time" TEXT(30) NOT NULL DEFAULT '',
  "call_count" INTEGER NOT NULL DEFAULT 0,
  "create_user" TEXT(30) NOT NULL,
  "update_user" TEXT(30) NOT NULL,
  "create_time" TEXT NOT NULL,
  "update_time" TEXT NOT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS "ay_api_key_access_key"
ON "ay_api_key" ("access_key" ASC);

CREATE UNIQUE INDEX IF NOT EXISTS "ay_api_key_name"
ON "ay_api_key" ("name" ASC);

-- API调用日志表
CREATE TABLE IF NOT EXISTS "ay_api_log" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
  "key_id" INTEGER NOT NULL DEFAULT 0,
  "key_name" TEXT(50) NOT NULL DEFAULT '',
  "uri" TEXT(255) NOT NULL DEFAULT '',
  "method" TEXT(10) NOT NULL DEFAULT '',
  "user_ip" TEXT(64) NOT NULL DEFAULT '',
  "result" TEXT(255) NOT NULL DEFAULT '',
  "cost" INTEGER NOT NULL DEFAULT 0,
  "create_time" TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS "ay_api_log_key"
ON "ay_api_log" ("key_id" ASC);

-- 菜单与权限配置（幂等：ay_menu 用 OR IGNORE，动作/权限用 WHERE NOT EXISTS 去重）
INSERT OR IGNORE INTO ay_menu (mcode, pcode, name, url, sorting, status, shortcut, ico, create_user, update_user, create_time, update_time)
VALUES ('M200', 'M110', 'API管理', '/admin/ApiKey/index', 410, '1', '0', 'fa-key', 'admin', 'admin', datetime('now'), datetime('now'));

INSERT INTO ay_menu_action (mcode, action)
SELECT t.mcode, t.action
FROM (
  SELECT 'M200' AS mcode, 'index' AS action
  UNION ALL SELECT 'M200', 'add'
  UNION ALL SELECT 'M200', 'mod'
  UNION ALL SELECT 'M200', 'del'
  UNION ALL SELECT 'M200', 'status'
  UNION ALL SELECT 'M200', 'log'
) t
WHERE NOT EXISTS (SELECT 1 FROM ay_menu_action a WHERE a.mcode = t.mcode AND a.action = t.action);

INSERT INTO ay_role_level (rcode, level)
SELECT t.rcode, t.level
FROM (
  SELECT 'R101' AS rcode, '/admin/ApiKey/index' AS level
  UNION ALL SELECT 'R101', '/admin/ApiKey/add'
  UNION ALL SELECT 'R101', '/admin/ApiKey/mod'
  UNION ALL SELECT 'R101', '/admin/ApiKey/del'
  UNION ALL SELECT 'R101', '/admin/ApiKey/status'
  UNION ALL SELECT 'R101', '/admin/ApiKey/log'
) t
WHERE NOT EXISTS (SELECT 1 FROM ay_role_level r WHERE r.rcode = t.rcode AND r.level = t.level);

COMMIT TRANSACTION;
PRAGMA foreign_keys = on;
