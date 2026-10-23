PRAGMA foreign_keys = off;
BEGIN TRANSACTION;

-- 迁移执行记录表：记录 data/migrate_*.sql 的执行情况
-- source 取值：auto=在线更新自动执行，manual=后台手动执行，cli=命令行脚本执行
-- status 取值：1=成功，0=失败
CREATE TABLE IF NOT EXISTS "ay_migration_log" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
  "filename" TEXT(100) NOT NULL,
  "source" TEXT(20) NOT NULL DEFAULT 'manual',
  "status" TEXT(1) NOT NULL DEFAULT '1',
  "message" TEXT(500) NOT NULL DEFAULT '',
  "patch_version" TEXT(20) NOT NULL DEFAULT '',
  "create_time" TEXT NOT NULL,
  "update_time" TEXT NOT NULL
);

-- 同一迁移文件只保留最新一条执行记录，重复执行时更新
CREATE UNIQUE INDEX IF NOT EXISTS "ay_migration_log_filename"
ON "ay_migration_log" ("filename" ASC);

CREATE INDEX IF NOT EXISTS "ay_migration_log_status"
ON "ay_migration_log" ("status" ASC);

COMMIT TRANSACTION;
PRAGMA foreign_keys = on;
