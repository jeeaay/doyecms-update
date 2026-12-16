<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 * @author XingMeng
 * @email hnxsh@foxmail.com
 * @date 2018年8月14日
 * 基于GitHub/Gitee的补丁更新系统
 */
namespace app\admin\controller\system;

use core\basic\Controller;
use core\basic\Model;
use core\basic\ZipExtractor;
use core\basic\SchemaUpgrader;

class UpgradeController extends Controller
{
    // GitHub仓库地址
    private $github_repo = 'https://raw.githubusercontent.com/jeeaay/doyecms-update/refs/heads/master';
    // Gitee仓库地址
    private $gitee_repo = 'https://gitee.com/jeay/doyecms-update/raw/master';

    // 本地测试模式 - 设置为true时使用本地update_list.txt文件
    private $local_test_mode = false;

    // 当前使用的仓库
    private $current_repo;

    // 远程更新目录缓存（新格式 updates.json 或旧版 update_list.txt）
    private $catalog_cache = array();

    // 已安装补丁列表文件
    private $applied_file;

    // 补丁列表文件
    private $update_list_file;

    // 迁移 SQL 目录
    private $migration_dir;

    public function __construct()
    {
        error_reporting(0);
        $this->applied_file = ROOT_PATH . '/update_apply.txt';
        $this->update_list_file = ROOT_PATH . '/update_list.txt';
        $this->migration_dir = $this->resolveMigrationDir();

        // 优先使用Gitee，失败时使用GitHub
        $this->current_repo = $this->gitee_repo;

        // 确保已安装补丁列表文件存在
        if (!file_exists($this->applied_file)) {
            file_put_contents($this->applied_file, '');
        }
    }

    /**
     * 自适应解析迁移 SQL 目录，兼容 ROOT_PATH 指向项目根或 www 子目录的部署
     */
    private function resolveMigrationDir()
    {
        $candidates = array(
            ROOT_PATH . '/data',
            ROOT_PATH . '/../data',
            DOC_PATH . '/data',
            DOC_PATH . '/../data'
        );

        foreach ($candidates as $dir) {
            $normalized = str_replace('\\', '/', $dir);
            if (is_dir($normalized)) {
                $real = realpath($normalized);
                if ($real !== false) {
                    return str_replace('\\', '/', $real);
                }
                return $normalized;
            }
        }

        // 全部不可用时退回默认路径，由调用方处理空列表
        return ROOT_PATH . '/data';
    }

    public function index()
    {
        $patches = $this->getPatchList();
        $this->assign('patches', $patches);
        $this->assign('migrations', $this->getMigrationList());
        $this->assign('migration_dir', $this->migration_dir);
        $this->display('system/upgrade.html');
    }

    /**
     * 检查更新
     */
    public function check()
    {
        try {
            $catalog = $this->loadRemoteCatalog();
            if ($catalog === false) {
                json(0, '无法连接到更新服务器，请检查网络连接或仓库配置。调试信息请访问：?p=/Upgrade/debug');
            }

            $patches = $this->comparePatchList($catalog);

            if (empty($patches)) {
                json(1, '您的系统已是最新版本！');
            } else {
                json(1, $patches);
            }

        } catch (\Exception $e) {
            json(0, '检查更新失败：' . $e->getMessage());
        }
    }
    /**
     * 调试连接
     */
    public function debug()
    {
        $debug_info = [];

        // 测试GitHub连接
        $github_url = $this->github_repo . '/update_list.txt';
        $debug_info['github'] = [
            'url' => $github_url,
            'status' => 'testing...'
        ];

        // 测试GitHub连接
         $github_result = $this->testConnection($github_url);
         $debug_info['github']['status'] = $github_result['status'];
         if ($github_result['success']) {
             $debug_info['github']['content'] = substr($github_result['content'], 0, 200) . '...';
             $debug_info['github']['method'] = $github_result['method'];
         } else {
             $debug_info['github']['error'] = $github_result['error'];
         }

         // 测试Gitee连接
         $gitee_url = $this->gitee_repo . '/update_list.txt';
         $debug_info['gitee'] = [
             'url' => $gitee_url,
             'status' => 'testing...'
         ];

         $gitee_result = $this->testConnection($gitee_url);
         $debug_info['gitee']['status'] = $gitee_result['status'];
         if ($gitee_result['success']) {
             $debug_info['gitee']['content'] = substr($gitee_result['content'], 0, 200) . '...';
             $debug_info['gitee']['method'] = $gitee_result['method'];
         } else {
             $debug_info['gitee']['error'] = $gitee_result['error'];
         }

        // 输出调试信息
        echo '<h2>DoyeCMS 更新系统调试信息</h2>';
        echo '<h3>仓库连接测试</h3>';
        echo '<pre>' . print_r($debug_info, true) . '</pre>';

        echo '<h3>配置说明</h3>';
        echo '<p>1. 请在 UpgradeController.php 中配置正确的仓库地址</p>';
        echo '<p>2. 确保仓库中存在 /update_list.txt 文件</p>';
        echo '<p>3. 确保服务器可以访问外网</p>';
        echo '<p>4. 如果使用HTTPS，请确保SSL证书配置正确</p>';

        echo '<h3>PHP配置检查</h3>';
        echo '<p>allow_url_fopen: ' . (ini_get('allow_url_fopen') ? '已启用' : '已禁用') . '</p>';
        echo '<p>openssl: ' . (extension_loaded('openssl') ? '已安装' : '未安装') . '</p>';
        echo '<p>curl: ' . (extension_loaded('curl') ? '已安装' : '未安装') . '</p>';
        echo '<p>zip: ' . (extension_loaded('zip') ? '已安装' : '未安装（将使用纯PHP解压）') . '</p>';
        echo '<p>zlib: ' . (extension_loaded('zlib') ? '已安装' : '未安装（缺少zip扩展时无法解压压缩包）') . '</p>';
    }

    /**
     * 标记补丁安装完成（文件已由压缩包或逐文件方式应用）
     */
    public function install()
    {
        if (!$_POST) {
            json(0, '请求方式错误');
        }

        $version = post('version');
        if (!$version) {
            json(0, '请指定要安装的补丁版本');
        }

        // 检查版本格式
        if (!$this->isValidVersion($version)) {
            json(0, '补丁版本格式错误');
        }

        // 检查是否可以安装（版本顺序检查）
        if (!$this->canInstallPatch($version)) {
            json(0, '不能跳版本安装，请按顺序安装补丁');
        }

        // 检查补丁是否已安装
        if ($this->isPatchApplied($version)) {
            json(0, '该补丁已经安装');
        }

        try {
            // 记录已安装补丁
            $this->recordAppliedPatch($version);

            // 清理缓存
            $this->clearCache();

            json(1, '补丁安装成功！');

        } catch (\Exception $e) {
            json(0, '安装失败：' . $e->getMessage());
        }
    }

    /**
     * 完成补丁安装（在所有文件下载完成后调用）
     */
    public function finishInstall()
    {
        if (!$_POST) {
            json(0, '请求方式错误');
        }

        $version = post('version');
        if (!$version) {
            json(0, '请指定版本号');
        }

        // 检查版本格式
        if (!$this->isValidVersion($version)) {
            json(0, '版本号格式错误');
        }

        try {
            // 执行SQL迁移
            $this->executeSql($version);

            // 记录已安装补丁
            $this->recordAppliedPatch($version);

            // 清理缓存
            $this->clearCache();

            json(1, '补丁安装完成！');

        } catch (\Exception $e) {
            json(0, '完成安装失败：' . $e->getMessage());
        }
    }

    /**
     * 执行SQL迁移
     */
    private function executeSql($version)
    {
        // 1. 获取该版本所有文件列表
        $files = $this->getPatchFileList($version);

        // 2. 筛选出 .sql 文件
        $sqlFiles = array();
        foreach ($files as $file) {
            if (substr($file, -4) === '.sql' && strpos($file, 'data/') === 0) {
                $sqlFiles[] = $file;
            }
        }

        if (empty($sqlFiles)) {
            return; // 没有SQL文件，无需迁移
        }

        // 3. 获取数据库配置
        $dbConfig = $this->config('database');
        if (!$dbConfig || $dbConfig['type'] !== 'sqlite') {
             // 目前只支持 SQLite 自动备份迁移，MySQL 暂不处理或需另行实现
             // 如果是MySQL，可以直接执行SQL，但这里主要针对 user requirement: "备份客户端的数据库为原数据库名_年月日时分秒.db.bk"
             if ($dbConfig['type'] !== 'sqlite') {
                 // 简单支持 MySQL 执行 SQL，不备份（或视需求而定）
                 // $this->executeMysqlMigration($sqlFiles);
                 return;
             }
        }

        $dbPath = $dbConfig['dbname'];
        $fullDbPath = ROOT_PATH . $dbPath;

        if (!file_exists($fullDbPath)) {
            throw new \Exception('数据库文件不存在：' . $fullDbPath);
        }

        // 4. 备份数据库
        $backupName = str_replace('.db', '_' . date('YmdHis') . '.db.bk', basename($dbPath));
        $backupPath = dirname($fullDbPath) . '/' . $backupName;

        if (!copy($fullDbPath, $backupPath)) {
            throw new \Exception('数据库备份失败，无法继续执行迁移。');
        }

        // 5. 执行 SQL
        // 使用 SQLite3 连接（框架默认驱动，无需 pdo_sqlite 扩展）
        try {
            $sqlite = new \SQLite3($fullDbPath);
            $sqlite->busyTimeout(15 * 1000);
            $this->ensureMigrationLogTable($sqlite);

            foreach ($sqlFiles as $sqlFile) {
                // 通过 migration_dir 定位真实文件，兼容 ROOT_PATH 指向 www 的部署
                $sqlFilePath = $this->migration_dir . '/' . basename($sqlFile);
                if (file_exists($sqlFilePath)) {
                    $sqlContent = file_get_contents($sqlFilePath);
                    if ($sqlContent) {
                        try {
                            $sqlContent = SchemaUpgrader::applyIdempotentAlters($sqlite, $sqlContent);
                        } catch (\Exception $schemaError) {
                            $this->recordMigration($sqlite, basename($sqlFile), 'auto', '0', $schemaError->getMessage(), $version);
                            throw $schemaError;
                        }
                        $result = $sqlite->exec($sqlContent);
                        if ($result === false) {
                            $err = $sqlite->lastErrorMsg();
                            $this->recordMigration($sqlite, basename($sqlFile), 'auto', '0', $err, $version);
                            throw new \Exception('SQL 文件 ' . basename($sqlFile) . ' 执行失败：' . $err);
                        }
                        $this->recordMigration($sqlite, basename($sqlFile), 'auto', '1', '', $version);
                    }
                }
            }
            $sqlite->close();
        } catch (\Exception $e) {
            // 恢复备份：用备份覆盖回去
            copy($backupPath, $fullDbPath);
            throw new \Exception('SQL迁移失败，已回滚数据库。错误信息：' . $e->getMessage());
        }
    }

    /**
     * 获取当前 SQLite 数据库完整路径
     */
    private function getSqliteDbPath()
    {
        $dbConfig = $this->config('database');
        if (!$dbConfig || $dbConfig['type'] !== 'sqlite') {
            throw new \Exception('当前数据库类型不是 SQLite，无法执行迁移合并。');
        }

        $dbPath = $dbConfig['dbname'];
        $fullDbPath = ROOT_PATH . $dbPath;

        if (!file_exists($fullDbPath)) {
            throw new \Exception('数据库文件不存在：' . $fullDbPath);
        }

        return $fullDbPath;
    }

    /**
     * 打开 SQLite 连接并确保迁移记录表存在
     */
    private function openSqliteWithLogTable()
    {
        $fullDbPath = $this->getSqliteDbPath();
        $sqlite = new \SQLite3($fullDbPath);
        $sqlite->busyTimeout(15 * 1000);
        $this->ensureMigrationLogTable($sqlite);
        return $sqlite;
    }

    /**
     * 确保迁移记录表存在（与 data/升级4.0版本迁移.sql 保持一致）
     */
    private function ensureMigrationLogTable($sqlite)
    {
        $sqlite->exec('CREATE TABLE IF NOT EXISTS "ay_migration_log" (
            "id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            "filename" TEXT(100) NOT NULL,
            "source" TEXT(20) NOT NULL DEFAULT \'manual\',
            "status" TEXT(1) NOT NULL DEFAULT \'1\',
            "message" TEXT(500) NOT NULL DEFAULT \'\',
            "patch_version" TEXT(20) NOT NULL DEFAULT \'\',
            "create_time" TEXT NOT NULL,
            "update_time" TEXT NOT NULL
        )');
        $sqlite->exec('CREATE UNIQUE INDEX IF NOT EXISTS "ay_migration_log_filename" ON "ay_migration_log" ("filename" ASC)');
        $sqlite->exec('CREATE INDEX IF NOT EXISTS "ay_migration_log_status" ON "ay_migration_log" ("status" ASC)');
    }

    /**
     * 记录迁移执行结果（同一 filename 覆盖旧记录）
     */
    private function recordMigration($sqlite, $filename, $source, $status, $message = '', $patchVersion = '')
    {
        $filename = \SQLite3::escapeString($filename);
        $source = \SQLite3::escapeString($source);
        $status = $status === '1' ? '1' : '0';
        $message = \SQLite3::escapeString(mb_substr((string) $message, 0, 500));
        $patchVersion = \SQLite3::escapeString($patchVersion);
        $now = date('Y-m-d H:i:s');

        $sql = "INSERT INTO ay_migration_log (filename, source, status, message, patch_version, create_time, update_time)
                VALUES ('$filename', '$source', '$status', '$message', '$patchVersion', '$now', '$now')
                ON CONFLICT(filename) DO UPDATE SET
                    source = excluded.source,
                    status = excluded.status,
                    message = excluded.message,
                    patch_version = excluded.patch_version,
                    update_time = excluded.update_time";
        $sqlite->exec($sql);
    }

    /**
     * 扫描 data/升级4.0版本迁移.sql 及 data/migrate_*.sql 并合并执行记录
     */
    private function getMigrationList()
    {
        $files = array();
        $mergedFile = $this->migration_dir . '/升级4.0版本迁移.sql';
        if (file_exists($mergedFile)) {
            $files[] = $mergedFile;
        }
        $legacyFiles = glob($this->migration_dir . '/migrate_*.sql');
        if ($legacyFiles) {
            foreach ($legacyFiles as $legacyFile) {
                if (! in_array($legacyFile, $files, true)) {
                    $files[] = $legacyFile;
                }
            }
        }
        if (!$files) {
            $files = array();
        }

        // 读取执行记录
        $logs = array();
        try {
            $fullDbPath = $this->getSqliteDbPath();
            $sqlite = new \SQLite3($fullDbPath);
            $sqlite->busyTimeout(5000);
            $this->ensureMigrationLogTable($sqlite);
            $rs = $sqlite->query('SELECT filename, source, status, message, patch_version, update_time FROM ay_migration_log');
            while ($row = $rs->fetchArray(SQLITE3_ASSOC)) {
                $logs[$row['filename']] = $row;
            }
            $sqlite->close();
        } catch (\Exception $e) {
            // 数据库不可用时仅返回文件列表
        }

        $list = array();
        foreach ($files as $file) {
            $filename = basename($file);
            $log = isset($logs[$filename]) ? $logs[$filename] : null;
            // 模板通过 [value->field] 访问，需返回对象
            $list[] = (object) array(
                'filename' => $filename,
                'size' => filesize($file),
                'mtime' => date('Y-m-d H:i:s', filemtime($file)),
                'status' => $log ? $log['status'] : '',
                'source' => $log ? $log['source'] : '',
                'message' => $log ? $log['message'] : '',
                'patch_version' => $log ? $log['patch_version'] : '',
                'run_time' => $log ? $log['update_time'] : ''
            );
        }

        // 按文件名排序，保证稳定
        usort($list, function ($a, $b) {
            return strcmp($a->filename, $b->filename);
        });

        return $list;
    }

    /**
     * 手动执行单个迁移文件（POST）
     */
    public function runMigration()
    {
        if (!$_POST) {
            json(0, '请求方式错误');
        }

        $filename = post('filename');
        if (!$filename || ($filename !== '升级4.0版本迁移.sql' && !preg_match('/^migrate_[A-Za-z0-9_]+\.sql$/', $filename))) {
            json(0, '迁移文件名不合法');
        }

        $filePath = $this->migration_dir . '/' . $filename;
        if (!file_exists($filePath)) {
            json(0, '迁移文件不存在：' . $filename);
        }

        try {
            $result = $this->executeMigrationFile($filename, 'manual');
            if ($result['success']) {
                json(1, '迁移执行成功：' . $filename);
            } else {
                json(0, '迁移执行失败：' . $result['message']);
            }
        } catch (\Exception $e) {
            json(0, '迁移执行异常：' . $e->getMessage());
        }
    }

    /**
     * 手动执行所有未成功迁移（POST）
     */
    public function runAllMigrations()
    {
        if (!$_POST) {
            json(0, '请求方式错误');
        }

        try {
            $list = $this->getMigrationList();
            $pending = array();
            foreach ($list as $item) {
                if ($item->status !== '1') {
                    $pending[] = $item->filename;
                }
            }

            if (empty($pending)) {
                json(1, '所有迁移均已成功执行，无需重复运行');
            }

            $success = array();
            $failed = array();
            foreach ($pending as $filename) {
                $result = $this->executeMigrationFile($filename, 'manual');
                if ($result['success']) {
                    $success[] = $filename;
                } else {
                    $failed[] = $filename . '（' . $result['message'] . '）';
                }
            }

            if (empty($failed)) {
                json(1, '共执行 ' . count($success) . ' 个迁移，全部成功');
            } else {
                json(0, '成功 ' . count($success) . ' 个，失败 ' . count($failed) . ' 个：' . implode('、', $failed));
            }
        } catch (\Exception $e) {
            json(0, '批量迁移异常：' . $e->getMessage());
        }
    }

    /**
     * 执行单个迁移文件并写入记录，返回执行结果
     */
    private function executeMigrationFile($filename, $source)
    {
        $filePath = $this->migration_dir . '/' . $filename;
        $sqlContent = file_get_contents($filePath);
        if ($sqlContent === false) {
            return array('success' => false, 'message' => '读取文件失败');
        }

        $sqlite = $this->openSqliteWithLogTable();
        try {
            $sqlContent = SchemaUpgrader::applyIdempotentAlters($sqlite, $sqlContent);
            $result = $sqlite->exec($sqlContent);
            if ($result === false) {
                $err = $sqlite->lastErrorMsg();
                $this->recordMigration($sqlite, $filename, $source, '0', $err);
                $sqlite->close();
                return array('success' => false, 'message' => $err);
            }
            $this->recordMigration($sqlite, $filename, $source, '1', '');
            $sqlite->close();
            return array('success' => true, 'message' => '');
        } catch (\Exception $e) {
            $err = $e->getMessage();
            $this->recordMigration($sqlite, $filename, $source, '0', $err);
            $sqlite->close();
            return array('success' => false, 'message' => $err);
        }
    }

    /**
     * 获取补丁列表
     */
    private function getPatchList()
    {
        $catalog = $this->loadRemoteCatalog();
        if ($catalog === false) {
            $catalog = array();
        }
        return $this->comparePatchList($catalog);
    }

    /**
     * 加载远程更新目录（优先新格式 updates.json，兼容旧版 update_list.txt）
     *
     * @return array|false
     */
    private function loadRemoteCatalog()
    {
        $catalog = $this->loadRemoteCatalogRaw();
        if ($catalog === false) {
            return false;
        }
        return $this->filterCatalogForCurrentVersion($catalog);
    }

    /**
     * 过滤当前版本不需要展示的历史更新包：
     * 升级到 4.0+ 后不再显示 3.x 日期式旧版本。
     *
     * @param array $catalog 更新目录
     * @return array
     */
    private function filterCatalogForCurrentVersion($catalog)
    {
        if (!is_array($catalog) || !$this->isCurrentVersionAtLeast400()) {
            return $catalog;
        }
        $filtered = array();
        foreach ($catalog as $entry) {
            $id = '';
            if (is_array($entry) && isset($entry['id'])) {
                $id = (string) $entry['id'];
            } elseif (is_string($entry)) {
                $id = $entry;
            }
            if ($id !== '' && $this->isLegacyDateVersion($id)) {
                continue;
            }
            $filtered[] = $entry;
        }
        return $filtered;
    }

    /**
     * 当前系统版本是否已达到 4.0.0
     *
     * @return bool
     */
    private function isCurrentVersionAtLeast400()
    {
        $current = (string) \core\basic\Config::get('app_version');
        if ($current === '' && defined('APP_VERSION')) {
            $current = (string) APP_VERSION;
        }
        return $current !== '' && version_compare($current, '4.0.0', '>=');
    }

    /**
     * 加载原始远程更新目录（未按当前版本过滤）
     *
     * @return array|false
     */
    private function loadRemoteCatalogRaw()
    {
        if ($this->local_test_mode) {
            $local_json = ROOT_PATH . '/update/updates.json';
            if (is_file($local_json)) {
                $parsed = $this->parseRemoteCatalog(file_get_contents($local_json));
                if ($parsed !== false) {
                    $this->current_repo = 'local';
                    return $parsed;
                }
            }
            if (is_file($this->update_list_file)) {
                $this->current_repo = 'local';
                return $this->parseLegacyUpdateList(file_get_contents($this->update_list_file));
            }
            return false;
        }

        $repos = array($this->gitee_repo, $this->github_repo);

        // 优先在所有仓库中寻找新版 JSON 索引，避免某个仓库旧缓存/404 时回退到旧版清单而漏掉 4.0+ 更新
        foreach ($repos as $repo_url) {
            $catalog = $this->fetchRemoteJsonCatalog($repo_url);
            if ($catalog !== false) {
                $this->current_repo = $repo_url;
                return $catalog;
            }
        }

        // 全部仓库均无新版索引时再兼容旧版 update_list.txt
        foreach ($repos as $repo_url) {
            $catalog = $this->fetchRemoteLegacyCatalog($repo_url);
            if ($catalog !== false) {
                $this->current_repo = $repo_url;
                return $catalog;
            }
        }
        return false;
    }

    /**
     * 获取新版 JSON 更新目录
     *
     * @param string $repo_url 仓库地址
     * @return array|false
     */
    private function fetchRemoteJsonCatalog($repo_url)
    {
        $cache_key = $repo_url . '|json';
        if (array_key_exists($cache_key, $this->catalog_cache)) {
            return $this->catalog_cache[$cache_key];
        }
        $url = $repo_url . '/updates.json';
        $json_text = $this->fetchRemoteText($url);
        if ($json_text === false) {
            // 部分 CDN/raw 地址首次访问可能缓存 404，追加时间戳重试一次
            $json_text = $this->fetchRemoteText($url . '?t=' . time());
        }
        if ($json_text === false) {
            $this->catalog_cache[$cache_key] = false;
            return false;
        }
        $parsed = $this->parseRemoteCatalog($json_text);
        $this->catalog_cache[$cache_key] = $parsed;
        return $parsed;
    }

    /**
     * 获取旧版 update_list.txt 更新目录
     *
     * @param string $repo_url 仓库地址
     * @return array|false
     */
    private function fetchRemoteLegacyCatalog($repo_url)
    {
        $cache_key = $repo_url . '|legacy';
        if (array_key_exists($cache_key, $this->catalog_cache)) {
            return $this->catalog_cache[$cache_key];
        }
        $legacy_text = $this->fetchRemoteText($repo_url . '/update_list.txt');
        if ($legacy_text === false) {
            $this->catalog_cache[$cache_key] = false;
            return false;
        }
        $parsed = $this->parseLegacyUpdateList($legacy_text);
        $this->catalog_cache[$cache_key] = $parsed;
        return $parsed;
    }

    /**
     * 解析新格式 updates.json
     *
     * @param string $text JSON 内容
     * @return array|false
     */
    private function parseRemoteCatalog($text)
    {
        $decoded = json_decode((string) $text, true);
        if (!is_array($decoded)) {
            return false;
        }
        $raw_list = isset($decoded['packages']) && is_array($decoded['packages']) ? $decoded['packages'] : $decoded;
        $catalog = array();
        foreach ($raw_list as $entry) {
            if (is_string($entry)) {
                $entry = array('id' => $entry, 'version' => $entry, 'type' => 'legacy');
            }
            if (!is_array($entry)) {
                continue;
            }
            $normalized = $this->normalizeCatalogEntry($entry);
            if ($normalized !== null) {
                $catalog[] = $normalized;
            }
        }
        return $catalog;
    }

    /**
     * 解析旧版 update_list.txt
     *
     * @param string $text 文本内容
     * @return array
     */
    private function parseLegacyUpdateList($text)
    {
        $catalog = array();
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $normalized = $this->normalizeCatalogEntry(array(
                'id' => $line,
                'version' => $line,
                'type' => 'legacy'
            ));
            if ($normalized !== null) {
                $catalog[] = $normalized;
            }
        }
        return $catalog;
    }

    /**
     * 规范化单个更新包元数据
     *
     * @param array $entry 原始元数据
     * @return array|null
     */
    private function normalizeCatalogEntry(array $entry)
    {
        $id = trim((string) (isset($entry['id']) ? $entry['id'] : (isset($entry['version']) ? $entry['version'] : '')));
        if ($id === '' || !$this->isValidVersion($id)) {
            return null;
        }
        $version = trim((string) (isset($entry['version']) ? $entry['version'] : $id));
        if ($version === '') {
            $version = $id;
        }
        $type = strtolower(trim((string) (isset($entry['type']) ? $entry['type'] : '')));
        $package = trim((string) (isset($entry['package']) ? $entry['package'] : ''));
        if ($type === '') {
            $type = ($package !== '' || $this->isSemanticVersion($id)) ? 'archive' : 'legacy';
        }
        if ($type === 'archive' && $package === '') {
            $package = $id . '/update.zip';
        }
        if ($type !== 'archive') {
            $type = 'legacy';
            $package = '';
        }
        $title = trim((string) (isset($entry['title']) ? $entry['title'] : ''));
        $update_time = trim((string) (isset($entry['update_time']) ? $entry['update_time'] : ''));
        if ($update_time === '') {
            $update_time = $this->formatVersionTime($id);
        }
        $content = '';
        if (isset($entry['content'])) {
            $content = $entry['content'];
        } elseif (isset($entry['update_content'])) {
            $content = $entry['update_content'];
        } elseif (isset($entry['changelog'])) {
            $content = $entry['changelog'];
        }
        return array(
            'id' => $id,
            'version' => $version,
            'type' => $type,
            'package' => ltrim($package, '/'),
            'title' => $title,
            'update_time' => $update_time,
            'content' => $this->normalizeUpdateContent($content),
            'size' => isset($entry['size']) ? (int) $entry['size'] : 0,
            'sha256' => strtolower(trim((string) (isset($entry['sha256']) ? $entry['sha256'] : '')))
        );
    }

    /**
     * 规范化更新内容为字符串数组
     *
     * @param mixed $content 更新内容
     * @return array
     */
    private function normalizeUpdateContent($content)
    {
        $items = array();
        if (is_array($content)) {
            foreach ($content as $item) {
                if (is_string($item) || is_numeric($item)) {
                    $item = trim((string) $item);
                    if ($item !== '') {
                        $items[] = $item;
                    }
                }
            }
            return $items;
        }
        $content = trim((string) $content);
        if ($content === '') {
            return $items;
        }
        foreach (preg_split('/\r\n|\r|\n/', $content) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $items[] = $line;
            }
        }
        return $items;
    }

    /**
     * 获取远程文本内容
     *
     * @param string $url 地址
     * @return string|false
     */
    private function fetchRemoteText($url)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_USERAGENT => 'DoyeCMS-Updater/1.0',
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
                CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json, text/plain, */*',
                    'Cache-Control: no-cache',
                    'User-Agent: DoyeCMS-Updater/1.0'
                ]
            ]);
            $content = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            if ($content === false || $httpCode !== 200) {
                error_log('cURL failed to fetch: ' . $url . ' HTTP Code: ' . $httpCode . ' Error: ' . $error);
                return false;
            }
            return $content;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 30,
                'user_agent' => 'DoyeCMS-Updater/1.0',
                'header' => [
                    'Accept: application/json, text/plain, */*',
                    'Cache-Control: no-cache',
                    'Connection: close'
                ],
                'ignore_errors' => true
            ],
            'https' => [
                'method' => 'GET',
                'timeout' => 30,
                'user_agent' => 'DoyeCMS-Updater/1.0',
                'header' => [
                    'Accept: application/json, text/plain, */*',
                    'Cache-Control: no-cache',
                    'Connection: close'
                ],
                'ignore_errors' => true
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
                'SNI_enabled' => true
            ]
        ]);
        $status = 0;
        $content = @file_get_contents($url, false, $context);
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $header_line) {
                if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header_line, $m)) {
                    $status = (int) $m[1];
                }
            }
        }
        if ($content === false || ($status !== 0 && $status !== 200)) {
            $error = error_get_last();
            error_log('file_get_contents failed to fetch: ' . $url . ' HTTP Code: ' . $status . ' Error: ' . ($error['message'] ?? 'Unknown error'));
            return false;
        }
        return $content;
    }

    /**
     * 判断是否为旧版日期版本号（YYYYMMDDHH 或 YYYYMMDDHHMMSS）
     */
    private function isLegacyDateVersion($version)
    {
        return (bool) preg_match('/^\d{10}(\d{4})?$/', (string) $version);
    }

    /**
     * 判断是否为语义化版本号（如 4.0.0）
     */
    private function isSemanticVersion($version)
    {
        return (bool) preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', (string) $version);
    }

    /**
     * 校验版本标识是否合法
     */
    private function isValidVersion($version)
    {
        return $this->isLegacyDateVersion($version) || $this->isSemanticVersion($version);
    }

    /**
     * 版本号比较：3.x 旧日期版本始终早于 4.0+ 语义化版本
     */
    private function compareVersionStrings($a, $b)
    {
        $a = (string) $a;
        $b = (string) $b;
        $a_legacy = $this->isLegacyDateVersion($a);
        $b_legacy = $this->isLegacyDateVersion($b);
        if ($a_legacy && $b_legacy) {
            if (strlen($a) === 10) {
                $a .= '0000';
            }
            if (strlen($b) === 10) {
                $b .= '0000';
            }
            return strcmp($a, $b);
        }
        if ($a_legacy && !$b_legacy) {
            return -1;
        }
        if (!$a_legacy && $b_legacy) {
            return 1;
        }
        return version_compare($a, $b);
    }
    /**
     * 测试连接（用于调试）
     */
    private function testConnection($url)
    {
        $result = [
            'success' => false,
            'status' => '连接失败',
            'content' => '',
            'error' => '',
            'method' => ''
        ];

        // 优先尝试cURL
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_USERAGENT => 'DoyeCMS-Updater/1.0',
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
                CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2
            ]);

            $content = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);

            if ($content !== false && $httpCode === 200) {
                $result['success'] = true;
                $result['status'] = '连接成功 (cURL)';
                $result['content'] = $content;
                $result['method'] = 'cURL';
                return $result;
            } else {
                $result['error'] = 'cURL Error: ' . $error . ' (HTTP Code: ' . $httpCode . ')';
            }
        }

        // 备用方案：file_get_contents
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 10,
                'user_agent' => 'DoyeCMS-Updater/1.0',
                'ignore_errors' => true
            ],
            'https' => [
                'method' => 'GET',
                'timeout' => 10,
                'user_agent' => 'DoyeCMS-Updater/1.0',
                'ignore_errors' => true
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ]);

        $content = @file_get_contents($url, false, $context);
        if ($content !== false) {
            $result['success'] = true;
            $result['status'] = '连接成功 (file_get_contents)';
            $result['content'] = $content;
            $result['method'] = 'file_get_contents';
        } else {
            $error = error_get_last();
            $result['error'] = 'file_get_contents Error: ' . ($error['message'] ?? '未知错误');
        }

        return $result;
    }

    /**
     * 比较补丁列表，返回可用更新和已安装补丁
     */
    private function comparePatchList($remote_list)
    {
        $remote_list = $this->filterCatalogForCurrentVersion($remote_list);
        $applied_list = $this->getAppliedPatches();
        $catalog = array();
        if (is_array($remote_list)) {
            foreach ($remote_list as $entry) {
                if (is_string($entry)) {
                    $entry = $this->normalizeCatalogEntry(array('id' => $entry, 'version' => $entry, 'type' => 'legacy'));
                }
                if (is_array($entry) && isset($entry['id'])) {
                    $catalog[] = $entry;
                }
            }
        }

        // 按版本从旧到新排序，确定下一个可安装版本
        usort($catalog, function ($a, $b) {
            return $this->compareVersionStrings($a['id'], $b['id']);
        });
        $first_pending = null;
        foreach ($catalog as $entry) {
            if (!in_array($entry['id'], $applied_list, true)) {
                $first_pending = $entry['id'];
                break;
            }
        }

        $all_patches = array();
        foreach ($catalog as $entry) {
            $id = $entry['id'];
            $is_applied = in_array($id, $applied_list, true);
            $content = isset($entry['content']) && is_array($entry['content']) ? $entry['content'] : array();
            $all_patches[] = array(
                'id' => $id,
                'version' => isset($entry['version']) && $entry['version'] !== '' ? $entry['version'] : $id,
                'title' => isset($entry['title']) ? $entry['title'] : '',
                'update_time' => isset($entry['update_time']) && $entry['update_time'] !== '' ? $entry['update_time'] : $this->formatVersionTime($id),
                'content' => $content,
                'content_text' => implode("\n", $content),
                'type' => isset($entry['type']) ? $entry['type'] : 'legacy',
                'applied' => $is_applied,
                'can_install' => ($is_applied || $id !== $first_pending) ? false : true,
                'status' => $is_applied ? 'installed' : 'new'
            );
        }

        // 按版本号从新到旧展示
        usort($all_patches, function ($a, $b) {
            return $this->compareVersionStrings($b['id'], $a['id']);
        });
        return $all_patches;
    }

    /**
     * 获取已安装补丁列表
     */
    private function getAppliedPatches()
    {
        if (!file_exists($this->applied_file)) {
            return array();
        }

        $content = file_get_contents($this->applied_file);
        return array_values(array_filter(array_map('trim', explode("\n", $content)), function ($item) {
            return $item !== '';
        }));
    }

    /**
     * 检查补丁是否已安装
     */
    private function isPatchApplied($version)
    {
        $applied_list = $this->getAppliedPatches();
        return in_array($version, $applied_list, true);
    }

    /**
     * 检查是否可以安装补丁（按版本顺序检查）
     */
    private function canInstallPatch($version)
    {
        $applied_list = $this->getAppliedPatches();
        if (in_array($version, $applied_list, true)) {
            return true;
        }

        $catalog = $this->loadRemoteCatalog();
        if ($catalog === false) {
            return false;
        }
        usort($catalog, function ($a, $b) {
            return $this->compareVersionStrings($a['id'], $b['id']);
        });
        $has_pending_before = false;
        foreach ($catalog as $entry) {
            $id = $entry['id'];
            if ($id === $version) {
                return !$has_pending_before;
            }
            if (!in_array($id, $applied_list, true)) {
                $has_pending_before = true;
            }
        }
        return false;
    }

    /**
     * 下载并安装补丁
     */
    private function downloadAndInstallPatch($version)
    {
        // 创建临时目录
        $temp_dir = RUN_PATH . '/temp_patch_' . $version;
        if (!check_dir($temp_dir, true)) {
            throw new \Exception('无法创建临时目录');
        }

        try {
            // 下载补丁文件
            $patch_dir = $this->current_repo . '/' . $version;
            $this->downloadPatchFiles($patch_dir, $temp_dir, $version);

            // 备份现有文件
            $backup_dir = RUN_PATH . '/backup/patch_' . date('YmdHis');

            // 应用补丁
            $this->applyPatch($temp_dir, $backup_dir);

            // 清理临时文件
            path_delete($temp_dir, true);

            return true;

        } catch (\Exception $e) {
            // 清理临时文件
            if (is_dir($temp_dir)) {
                path_delete($temp_dir, true);
            }
            throw $e;
        }
    }

    /**
     * 下载补丁文件
     */
    private function downloadPatchFiles($patch_url, $temp_dir, $version)
    {
        // 获取补丁文件列表
        $files = $this->getPatchFileList($version);

        foreach ($files as $file) {
            $remote_file = $patch_url . '/' . $file;
            $local_file = $temp_dir . '/' . $file;

            // 创建目录
            $dir = dirname($local_file);
            if (!check_dir($dir, true)) {
                throw new \Exception('无法创建目录：' . $dir);
            }

            // 下载文件
            $content = @file_get_contents($remote_file);
            if ($content === false) {
                throw new \Exception('下载文件失败：' . $file);
            }

            if (!file_put_contents($local_file, $content)) {
                throw new \Exception('保存文件失败：' . $file);
            }
        }
    }

    /**
     * 获取补丁文件列表
     */
    private function getPatchFileList($version)
    {
        // 优先从file_list.txt读取文件列表
        $file_list_path = ROOT_PATH . '/update/' . $version . '/file_list.txt';
        if (file_exists($file_list_path)) {
            $content = file_get_contents($file_list_path);
            $files = array_filter(array_map('trim', explode("\n", $content)));
            return $files;
        }

        // 备用方案：从本地update目录扫描获取文件列表
        $patch_dir = ROOT_PATH . '/update/' . $version;
        if (!is_dir($patch_dir)) {
            return array();
        }

        $files = array();
        $this->scanPatchFiles($patch_dir, $patch_dir, $files);
        return $files;
    }

    /**
     * 缓存补丁文件清单到本地 update 目录，供完成安装阶段读取。
     *
     * @param string $version 补丁版本号
     * @param array $files 补丁文件列表
     * @return void
     */
    private function cachePatchFileList($version, array $files)
    {
        $patch_dir = ROOT_PATH . '/update/' . $version;
        if (!check_dir($patch_dir, true)) {
            throw new \Exception('无法创建补丁清单目录：' . $patch_dir);
        }

        $file_list_path = $patch_dir . '/file_list.txt';
        $content = implode("\n", $files);
        if ($content !== '') {
            $content .= "\n";
        }

        if (file_put_contents($file_list_path, $content) === false) {
            throw new \Exception('无法写入补丁清单文件：' . $file_list_path);
        }
    }

    /**
     * 获取远程补丁文件列表
     */
    public function getFileList()
    {
        if (!$_POST) {
            json(0, '请求方式错误');
        }

        $version = post('version');
        if (!$version) {
            json(0, '请指定版本号');
        }

        // 检查版本格式
        if (!$this->isValidVersion($version)) {
            json(0, '版本号格式错误');
        }

        try {
            // 尝试从远程获取file_list.txt
            $file_list_url = $this->current_repo . '/' . $version . '/file_list.txt';
            $file_list_content = null;

            // 使用cURL获取文件列表
            if (function_exists('curl_init')) {
                $ch = curl_init();
                curl_setopt_array($ch, [
                    CURLOPT_URL => $file_list_url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 30,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_USERAGENT => 'DoyeCMS-Updater/1.0',
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 3,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => false,
                    CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2
                ]);

                $file_list_content = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

                if ($file_list_content === false || $httpCode !== 200) {
                    $file_list_content = null;
                }
            }

            // 备用方案：使用file_get_contents
            if (!$file_list_content) {
                $file_list_content = @file_get_contents($file_list_url);
            }

            if (!$file_list_content) {
                json(0, '无法获取文件列表，请检查网络连接');
            }

            $files = array_filter(array_map('trim', explode("\n", $file_list_content)));

            if (empty($files)) {
                json(0, '文件列表为空');
            }

            // 将远程文件清单缓存到本地，供 finishInstall 阶段识别补丁中的 SQL 文件。
            $this->cachePatchFileList($version, $files);

            json(1, $files);

        } catch (\Exception $e) {
            json(0, '获取文件列表失败：' . $e->getMessage());
        }
    }

    /**
     * 下载并应用压缩包更新（优先使用版本目录下的 update.zip）
     * 返回 code=2 表示远端未提供压缩包，前端回退到逐文件下载方式。
     */
    public function downloadPackage()
    {
        if (!$_POST) {
            json(0, '请求方式错误');
        }

        $version = post('version');
        if (!$version) {
            json(0, '请指定版本号');
        }

        if (!$this->isValidVersion($version)) {
            json(0, '版本号格式错误');
        }

        if (!$this->canInstallPatch($version)) {
            json(0, '不能跳版本安装，请按顺序安装补丁');
        }

        if ($this->isPatchApplied($version)) {
            json(0, '该补丁已经安装');
        }

        $temp_dir = RUN_PATH . '/temp_patch_' . $version;
        if (is_dir($temp_dir)) {
            path_delete($temp_dir, true);
        }
        if (!check_dir($temp_dir, true)) {
            json(0, '无法创建临时目录');
        }

        try {
            $catalog = $this->loadRemoteCatalog();
            $package_rel = $version . '/update.zip';
            $expected_sha = '';
            if (is_array($catalog)) {
                foreach ($catalog as $item) {
                    if ($item['id'] === $version) {
                        if ((isset($item['type']) && $item['type'] !== 'archive') || empty($item['package'])) {
                            path_delete($temp_dir, true);
                            json(2, '该补丁为旧版逐文件格式，使用逐文件更新');
                        }
                        $package_rel = $item['package'];
                        $expected_sha = isset($item['sha256']) ? $item['sha256'] : '';
                        break;
                    }
                }
            }
            $package_url = $this->current_repo . '/' . ltrim($package_rel, '/');
            $zip_file = $temp_dir . '/update.zip';
            $download_result = $this->downloadRemoteFile($package_url, $zip_file);

            if ($download_result === 'not_found') {
                path_delete($temp_dir, true);
                json(2, '该补丁未提供压缩包，使用逐文件更新');
            }
            if ($download_result !== true) {
                throw new \Exception('下载更新压缩包失败');
            }
            if ($expected_sha !== '' && strtolower((string) hash_file('sha256', $zip_file)) !== $expected_sha) {
                throw new \Exception('更新压缩包 SHA-256 校验失败');
            }

            $zip_size = @filesize($zip_file);
            $extract_dir = $temp_dir . '/extract';
            ZipExtractor::extract($zip_file, $extract_dir);

            // 读取压缩包内清单并校验
            $manifest_file = $extract_dir . '/file_list.txt';
            if (!is_file($manifest_file)) {
                throw new \Exception('更新压缩包缺少 file_list.txt 清单');
            }
            $raw_files = file_get_contents($manifest_file);
            $files = array();
            foreach (explode("\n", (string) $raw_files) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $normalized = str_replace('\\', '/', $line);
                $normalized = ltrim($normalized, '/');
                if ($normalized === '' || preg_match('/^[a-zA-Z]:/', $normalized) || in_array('..', explode('/', $normalized), true)) {
                    throw new \Exception('更新清单包含非法路径：' . $line);
                }
                if ($normalized === 'file_list.txt') {
                    continue;
                }
                $files[$normalized] = true;
            }
            $files = array_keys($files);
            if (empty($files)) {
                throw new \Exception('更新压缩包文件清单为空');
            }

            // 比对解压内容与清单，避免写入非预期文件
            $extracted = array();
            $this->scanPatchFiles($extract_dir, $extract_dir, $extracted);
            $extracted = array_values(array_filter(array_map(function ($file) {
                return ltrim(str_replace('\\', '/', $file), '/');
            }, $extracted), function ($file) {
                return $file !== 'file_list.txt';
            }));
            $expected_sorted = $files;
            sort($expected_sorted);
            sort($extracted);
            if ($expected_sorted !== $extracted) {
                throw new \Exception('更新压缩包内容与文件清单不一致');
            }
            foreach ($files as $file) {
                if (!is_file($extract_dir . '/' . $file)) {
                    throw new \Exception('更新压缩包缺少文件：' . $file);
                }
            }

            // 清单不参与覆盖站点文件；缓存清单供 finishInstall 识别 SQL 迁移
            @unlink($manifest_file);
            $this->cachePatchFileList($version, $files);

            // 备份现有文件并应用补丁
            $backup_dir = RUN_PATH . '/backup/patch_' . date('YmdHis');
            $this->applyPatch($extract_dir, $backup_dir);

            path_delete($temp_dir, true);

            json(1, array(
                'files' => count($files),
                'size' => $zip_size,
                'extractor' => class_exists('ZipArchive') ? 'ziparchive' : 'pure-php'
            ));

        } catch (\Exception $e) {
            if (is_dir($temp_dir)) {
                path_delete($temp_dir, true);
            }
            json(0, '压缩包更新失败：' . $e->getMessage());
        }
    }

    /**
     * 下载远程二进制文件到本地
     *
     * @param string $url 远程地址
     * @param string $dest 本地保存路径
     * @return bool|string true 成功，'not_found' 远端不存在，false 其他失败
     */
    private function downloadRemoteFile($url, $dest)
    {
        if (function_exists('curl_init')) {
            $fp = @fopen($dest, 'wb');
            if (!$fp) {
                return false;
            }
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_FILE => $fp,
                CURLOPT_TIMEOUT => 300,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_USERAGENT => 'DoyeCMS-Updater/1.0',
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
                CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
                CURLOPT_HTTPHEADER => [
                    'Cache-Control: no-cache',
                    'User-Agent: DoyeCMS-Updater/1.0'
                ]
            ]);
            $ok = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            fclose($fp);

            if ($httpCode === 404) {
                @unlink($dest);
                return 'not_found';
            }
            if ($ok === false || $httpCode !== 200) {
                error_log('cURL failed to download: ' . $url . ' HTTP Code: ' . $httpCode . ' Error: ' . $error);
                @unlink($dest);
                return false;
            }
            return true;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 300,
                'user_agent' => 'DoyeCMS-Updater/1.0',
                'header' => [
                    'Cache-Control: no-cache',
                    'Connection: close'
                ],
                'ignore_errors' => true
            ],
            'https' => [
                'method' => 'GET',
                'timeout' => 300,
                'user_agent' => 'DoyeCMS-Updater/1.0',
                'header' => [
                    'Cache-Control: no-cache',
                    'Connection: close'
                ],
                'ignore_errors' => true
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ]);

        $status = 0;
        $content = @file_get_contents($url, false, $context);
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $header_line) {
                if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header_line, $m)) {
                    $status = (int) $m[1];
                }
            }
        }
        if ($status === 404) {
            return 'not_found';
        }
        if ($content === false || ($status !== 0 && $status !== 200)) {
            $error = error_get_last();
            error_log('file_get_contents failed to download: ' . $url . ' HTTP Code: ' . (string) $status . ' Error: ' . ($error['message'] ?? 'Unknown error'));
            return false;
        }
        if (file_put_contents($dest, $content) === false) {
            return false;
        }
        return true;
    }

    /**
     * 下载单个文件
     */
    public function downloadFile()
    {
        if (!$_POST) {
            json(0, '请求方式错误');
        }

        $version = post('version');
        $file_path = post('file');

        if (!$version || !$file_path) {
            json(0, '参数不完整');
        }

        // 检查版本格式
        if (!$this->isValidVersion($version)) {
            json(0, '版本号格式错误');
        }

        // 安全检查：防止路径遍历攻击
        if (strpos($file_path, '..') !== false || strpos($file_path, '\\') !== false) {
            json(0, '文件路径不合法');
        }

        try {
            // 构建远程文件URL
            $remote_file_url = $this->current_repo . '/' . $version . '/' . $file_path;

            // 下载文件内容
            $file_content = null;

            // 使用cURL下载文件
            if (function_exists('curl_init')) {
                $ch = curl_init();
                curl_setopt_array($ch, [
                    CURLOPT_URL => $remote_file_url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 60,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_USERAGENT => 'DoyeCMS-Updater/1.0',
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 3,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => false,
                    CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2
                ]);

                $file_content = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

                if ($file_content === false || $httpCode !== 200) {
                    $file_content = null;
                }
            }

            // 备用方案：使用file_get_contents
            if ($file_content === null) {
                $file_content = @file_get_contents($remote_file_url);
            }

            if ($file_content === false || $file_content === null) {
                json(0, '下载文件失败：' . $file_path);
            }

            // 确定目标文件路径
            $target_file = ROOT_PATH . '/' . $file_path;
            $target_dir = dirname($target_file);

            // 创建目标目录
            if (!check_dir($target_dir, true)) {
                json(0, '无法创建目录：' . $target_dir);
            }

            // 备份现有文件
            if (file_exists($target_file)) {
                $backup_dir = RUN_PATH . '/backup/patch_' . date('YmdHis');
                $backup_file = $backup_dir . '/' . $file_path;
                $backup_file_dir = dirname($backup_file);

                if (!check_dir($backup_file_dir, true)) {
                    json(0, '无法创建备份目录：' . $backup_file_dir);
                }

                if (!copy($target_file, $backup_file)) {
                    json(0, '备份文件失败：' . $file_path);
                }
            }

            // 保存文件
            if (!file_put_contents($target_file, $file_content)) {
                json(0, '保存文件失败：' . $file_path);
            }

            json(1, '文件下载成功：' . $file_path);

        } catch (\Exception $e) {
            json(0, '下载文件失败：' . $e->getMessage());
        }
    }

    /**
     * 扫描补丁文件
     */
    private function scanPatchFiles($dir, $base_dir, &$files)
    {
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item == '.' || $item == '..') {
                continue;
            }

            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->scanPatchFiles($path, $base_dir, $files);
            } else {
                $relative_path = str_replace($base_dir . '/', '', $path);
                $relative_path = str_replace('\\', '/', $relative_path);
                $files[] = $relative_path;
            }
        }
    }

    /**
     * 应用补丁
     */
    private function applyPatch($temp_dir, $backup_dir)
    {
        $files = array();
        $this->scanPatchFiles($temp_dir, $temp_dir, $files);

        foreach ($files as $file) {
            $source_file = $temp_dir . '/' . $file;
            $target_file = ROOT_PATH . '/' . $file;
            $backup_file = $backup_dir . '/' . $file;

            // 创建目标目录
            $target_dir = dirname($target_file);
            if (!check_dir($target_dir, true)) {
                throw new \Exception('无法创建目标目录：' . $target_dir);
            }

            // 备份现有文件
            if (file_exists($target_file)) {
                $backup_file_dir = dirname($backup_file);
                if (!check_dir($backup_file_dir, true)) {
                    throw new \Exception('无法创建备份目录：' . $backup_file_dir);
                }
                if (!copy($target_file, $backup_file)) {
                    throw new \Exception('备份文件失败：' . $file);
                }
            }

            // 复制新文件
            if (!copy($source_file, $target_file)) {
                throw new \Exception('复制文件失败：' . $file);
            }
        }
    }

    /**
     * 记录已安装补丁
     */
    private function recordAppliedPatch($version)
    {
        $applied_list = $this->getAppliedPatches();
        if (!in_array($version, $applied_list)) {
            $applied_list[] = $version;
            sort($applied_list);
            file_put_contents($this->applied_file, implode("\n", $applied_list) . "\n");
        }
    }

    /**
     * 格式化版本时间
     */
    private function formatVersionTime($version)
    {
        // 兼容旧格式 YYYYMMDDHH（10 位）：年月日时
        if (preg_match('/^(\d{4})(\d{2})(\d{2})(\d{2})$/', $version, $matches)) {
            return $matches[1] . '-' . $matches[2] . '-' . $matches[3] . ' ' . $matches[4] . ':00';
        }
        // 兼容新格式 YYYYMMDDHHMMSS（14 位）：年月日时分秒
        if (preg_match('/^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})$/', $version, $matches)) {
            return $matches[1] . '-' . $matches[2] . '-' . $matches[3] . ' ' . $matches[4] . ':' . $matches[5] . ':' . $matches[6];
        }
        return $version;
    }

    /**
     * 清理缓存
     */
    private function clearCache()
    {
        path_delete(RUN_PATH . '/cache');
        path_delete(RUN_PATH . '/complite');
        path_delete(RUN_PATH . '/config');
    }
}
