PRAGMA foreign_keys = off;
BEGIN TRANSACTION;

-- =============================================================================
-- 旧项目菜单补登迁移
-- 覆盖四个菜单：
--   M103 系统菜单    /admin/Menu/index          （老项目可能缺失或被禁用）
--   M133 专题管理    /admin/SpecPage/index      （migrate_spec_page.sql 已建表，此处兜底菜单）
--   M134 IP黑名单    /admin/IpBlacklist/index   （migrate_ip_blacklist.sql 已建表，此处兜底菜单）
--   M200 API管理     /admin/ApiKey/index        （migrate_api_key.sql 已建表，此处兜底菜单）
-- 幂等保证：
--   ay_menu         使用 INSERT OR IGNORE，再用 UPDATE 强制启用 status='1'
--   ay_menu_action  无逻辑唯一约束，使用 WHERE NOT EXISTS 去重
--   ay_role_level   无逻辑唯一约束，使用 WHERE NOT EXISTS 去重
-- =============================================================================

-- -----------------------------------------------------------------------------
-- 1. M103 系统菜单（父菜单 M101 系统管理）
-- -----------------------------------------------------------------------------
INSERT OR IGNORE INTO ay_menu (mcode, pcode, name, url, sorting, status, shortcut, ico, create_user, update_user, create_time, update_time)
VALUES ('M103', 'M101', '系统菜单', '/admin/Menu/index', 902, '1', '0', 'fa-bars', 'admin', 'admin', datetime('now'), datetime('now'));

UPDATE ay_menu
SET status = '1',
    pcode = 'M101',
    url = '/admin/Menu/index',
    ico = 'fa-bars',
    update_time = datetime('now')
WHERE mcode = 'M103';

INSERT INTO ay_menu_action (mcode, action)
SELECT t.mcode, t.action
FROM (
  SELECT 'M103' AS mcode, 'add' AS action
  UNION ALL SELECT 'M103', 'mod'
  UNION ALL SELECT 'M103', 'del'
) t
WHERE NOT EXISTS (SELECT 1 FROM ay_menu_action a WHERE a.mcode = t.mcode AND a.action = t.action);

INSERT INTO ay_role_level (rcode, level)
SELECT t.rcode, t.level
FROM (
  SELECT 'R101' AS rcode, '/admin/Menu/index' AS level
  UNION ALL SELECT 'R101', '/admin/Menu/add'
  UNION ALL SELECT 'R101', '/admin/Menu/mod'
  UNION ALL SELECT 'R101', '/admin/Menu/del'
) t
WHERE NOT EXISTS (SELECT 1 FROM ay_role_level r WHERE r.rcode = t.rcode AND r.level = t.level);

-- -----------------------------------------------------------------------------
-- 2. M133 专题管理（父菜单 M110 基础内容）
--    动作全集 = 基础 6 个（migrate_spec_page.sql）+ 语言 3 个（migrate_spec_language.sql）
-- -----------------------------------------------------------------------------
INSERT OR IGNORE INTO ay_menu (mcode, pcode, name, url, sorting, status, shortcut, ico, create_user, update_user, create_time, update_time)
VALUES ('M133', 'M110', '专题管理', '/admin/SpecPage/index', 403, '1', '0', 'fa-file-code-o', 'admin', 'admin', datetime('now'), datetime('now'));

UPDATE ay_menu
SET status = '1',
    pcode = 'M110',
    url = '/admin/SpecPage/index',
    ico = 'fa-file-code-o',
    update_time = datetime('now')
WHERE mcode = 'M133';

INSERT INTO ay_menu_action (mcode, action)
SELECT t.mcode, t.action
FROM (
  SELECT 'M133' AS mcode, 'index' AS action
  UNION ALL SELECT 'M133', 'add'
  UNION ALL SELECT 'M133', 'mod'
  UNION ALL SELECT 'M133', 'del'
  UNION ALL SELECT 'M133', 'generate'
  UNION ALL SELECT 'M133', 'translate'
  UNION ALL SELECT 'M133', 'getLanguageList'
  UNION ALL SELECT 'M133', 'addLanguage'
  UNION ALL SELECT 'M133', 'delLanguage'
) t
WHERE NOT EXISTS (SELECT 1 FROM ay_menu_action a WHERE a.mcode = t.mcode AND a.action = t.action);

INSERT INTO ay_role_level (rcode, level)
SELECT t.rcode, t.level
FROM (
  SELECT 'R101' AS rcode, '/admin/SpecPage/index' AS level
  UNION ALL SELECT 'R101', '/admin/SpecPage/add'
  UNION ALL SELECT 'R101', '/admin/SpecPage/mod'
  UNION ALL SELECT 'R101', '/admin/SpecPage/del'
  UNION ALL SELECT 'R101', '/admin/SpecPage/generate'
  UNION ALL SELECT 'R101', '/admin/SpecPage/translate'
  UNION ALL SELECT 'R101', '/admin/SpecPage/getLanguageList'
  UNION ALL SELECT 'R101', '/admin/SpecPage/addLanguage'
  UNION ALL SELECT 'R101', '/admin/SpecPage/delLanguage'
) t
WHERE NOT EXISTS (SELECT 1 FROM ay_role_level r WHERE r.rcode = t.rcode AND r.level = t.level);

-- -----------------------------------------------------------------------------
-- 3. M134 IP黑名单（父菜单 M110 基础内容）
-- -----------------------------------------------------------------------------
INSERT OR IGNORE INTO ay_menu (mcode, pcode, name, url, sorting, status, shortcut, ico, create_user, update_user, create_time, update_time)
VALUES ('M134', 'M110', 'IP黑名单', '/admin/IpBlacklist/index', 404, '1', '0', 'fa-ban', 'admin', 'admin', datetime('now'), datetime('now'));

UPDATE ay_menu
SET status = '1',
    pcode = 'M110',
    url = '/admin/IpBlacklist/index',
    ico = 'fa-ban',
    update_time = datetime('now')
WHERE mcode = 'M134';

INSERT INTO ay_menu_action (mcode, action)
SELECT t.mcode, t.action
FROM (
  SELECT 'M134' AS mcode, 'index' AS action
  UNION ALL SELECT 'M134', 'add'
  UNION ALL SELECT 'M134', 'mod'
  UNION ALL SELECT 'M134', 'del'
  UNION ALL SELECT 'M134', 'addRule'
  UNION ALL SELECT 'M134', 'modRule'
  UNION ALL SELECT 'M134', 'delRule'
  UNION ALL SELECT 'M134', 'saveSettings'
) t
WHERE NOT EXISTS (SELECT 1 FROM ay_menu_action a WHERE a.mcode = t.mcode AND a.action = t.action);

INSERT INTO ay_role_level (rcode, level)
SELECT t.rcode, t.level
FROM (
  SELECT 'R101' AS rcode, '/admin/IpBlacklist/index' AS level
  UNION ALL SELECT 'R101', '/admin/IpBlacklist/add'
  UNION ALL SELECT 'R101', '/admin/IpBlacklist/mod'
  UNION ALL SELECT 'R101', '/admin/IpBlacklist/del'
  UNION ALL SELECT 'R101', '/admin/IpBlacklist/addRule'
  UNION ALL SELECT 'R101', '/admin/IpBlacklist/modRule'
  UNION ALL SELECT 'R101', '/admin/IpBlacklist/delRule'
  UNION ALL SELECT 'R101', '/admin/IpBlacklist/saveSettings'
) t
WHERE NOT EXISTS (SELECT 1 FROM ay_role_level r WHERE r.rcode = t.rcode AND r.level = t.level);

-- -----------------------------------------------------------------------------
-- 4. M200 API管理（父菜单 M110 基础内容）
-- -----------------------------------------------------------------------------
INSERT OR IGNORE INTO ay_menu (mcode, pcode, name, url, sorting, status, shortcut, ico, create_user, update_user, create_time, update_time)
VALUES ('M200', 'M110', 'API管理', '/admin/ApiKey/index', 410, '1', '0', 'fa-key', 'admin', 'admin', datetime('now'), datetime('now'));

UPDATE ay_menu
SET status = '1',
    pcode = 'M110',
    url = '/admin/ApiKey/index',
    ico = 'fa-key',
    update_time = datetime('now')
WHERE mcode = 'M200';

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
