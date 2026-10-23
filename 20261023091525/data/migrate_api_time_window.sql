PRAGMA foreign_keys = off;
BEGIN TRANSACTION;

-- API 时间戳有效期配置（秒），默认 300 秒；后台“系统配置-API”可调整
INSERT INTO ay_config (name, value, type, sorting, description)
SELECT 'api_time_window', '300', 2, 255, 'API时间戳有效期(秒)'
WHERE NOT EXISTS (SELECT 1 FROM ay_config WHERE name = 'api_time_window');

COMMIT TRANSACTION;
PRAGMA foreign_keys = on;
