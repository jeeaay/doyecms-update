<?php
/**
 * 数据库结构兼容升级工具。
 *
 * 迁移 SQL 可包含 ALTER TABLE ... ADD COLUMN 字段补列语句；
 * SQLite 不支持 ADD COLUMN IF NOT EXISTS，这里在执行迁移前提取这些
 * ALTER 语句逐条执行，并忽略 duplicate column name，实现幂等补列。
 */
namespace core\basic;

class SchemaUpgrader
{
    /**
     * 执行并移除 SQL 中的幂等字段补列语句。
     *
     * @param \SQLite3 $db 数据库连接
     * @param string $sql 原始迁移 SQL
     * @return string 移除 ALTER 补列语句后的 SQL
     * @throws \Exception
     */
    public static function applyIdempotentAlters($db, $sql)
    {
        if (!is_string($sql) || $sql === '' || !is_object($db) || !method_exists($db, 'exec')) {
            return $sql;
        }

        $statements = array();
        $pattern = '/^[ \t]*ALTER[ \t]+TABLE[ \t]+[^\r\n;]+ADD[ \t]+COLUMN[ \t]+[^\r\n;]+;[ \t]*(?:\r?\n)?/mi';
        $cleanSql = preg_replace_callback($pattern, function ($matches) use (&$statements) {
            $statements[] = trim($matches[0]);
            return '';
        }, $sql);

        if ($cleanSql === null) {
            throw new \Exception('解析迁移 SQL 字段补列语句失败');
        }

        foreach ($statements as $statement) {
            $result = @$db->exec($statement);
            if ($result === false) {
                $message = $db->lastErrorMsg();
                if (stripos($message, 'duplicate column name') !== false) {
                    continue;
                }
                throw new \Exception('执行迁移字段补列失败：' . $message . ' | ' . $statement);
            }
        }

        return $cleanSql;
    }
}
