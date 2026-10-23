<?php
/**
 * API 密钥模型
 * 密钥规则：access_key = ak_ + 随机串；secret = sk_ + 随机串（明文存库，签名用）
 * secret_hash = md5(secret . secret_salt)（仅后台校验展示用，不参与签名）
 */
namespace app\admin\model\system;

use core\basic\Model;

class ApiKeyModel extends Model
{
    /**
     * 确保 ay_api_key / ay_api_log 表存在（幂等，兼容未跑迁移 SQL 的环境）。
     */
    public function ensureStorage()
    {
        $sqls = array(
            "CREATE TABLE IF NOT EXISTS ay_api_key (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                name TEXT(50) NOT NULL,
                access_key TEXT(64) NOT NULL,
                secret TEXT(64) NOT NULL,
                secret_hash TEXT(64) NOT NULL,
                secret_salt TEXT(16) NOT NULL,
                user_id INTEGER NOT NULL DEFAULT 0,
                acodes TEXT(255) NOT NULL DEFAULT '',
                status TEXT(1) NOT NULL DEFAULT '1',
                expire_time TEXT(30) NOT NULL DEFAULT '',
                remark TEXT(255) NOT NULL DEFAULT '',
                last_time TEXT(30) NOT NULL DEFAULT '',
                call_count INTEGER NOT NULL DEFAULT 0,
                create_user TEXT(30) NOT NULL,
                update_user TEXT(30) NOT NULL,
                create_time TEXT NOT NULL,
                update_time TEXT NOT NULL
            )",
            "CREATE UNIQUE INDEX IF NOT EXISTS ay_api_key_access_key ON ay_api_key (access_key ASC)",
            "CREATE UNIQUE INDEX IF NOT EXISTS ay_api_key_name ON ay_api_key (name ASC)",
            "CREATE TABLE IF NOT EXISTS ay_api_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                key_id INTEGER NOT NULL DEFAULT 0,
                key_name TEXT(50) NOT NULL DEFAULT '',
                uri TEXT(255) NOT NULL DEFAULT '',
                method TEXT(10) NOT NULL DEFAULT '',
                user_ip TEXT(64) NOT NULL DEFAULT '',
                result TEXT(255) NOT NULL DEFAULT '',
                cost INTEGER NOT NULL DEFAULT 0,
                create_time TEXT NOT NULL
            )"
        );
        foreach ($sqls as $sql) {
            $this->amd($sql);
        }
    }

    /**
     * 密钥列表（联用户表显示绑定账号）。
     */
    public function getList($keyword = '')
    {
        $query = parent::table('ay_api_key a')
            ->join(array('ay_user u', 'a.user_id=u.id', 'LEFT'))
            ->field('a.*,u.username AS bind_username')
            ->order('a.id DESC');
        if ($keyword !== '') {
            $query->like('a.name,a.access_key,a.remark', $keyword);
        }
        return $query->select();
    }

    /**
     * 单条密钥。
     */
    public function getKey($id)
    {
        return parent::table('ay_api_key')->where("id=$id")->find();
    }

    /**
     * 按名称或 access_key 查重。
     */
    public function checkKey($where)
    {
        return parent::table('ay_api_key')->where($where)->find();
    }

    /**
     * 新增密钥（$data 由控制器生成完整字段）。
     */
    public function addKey(array $data)
    {
        return parent::table('ay_api_key')->autoTime()->insert($data);
    }

    /**
     * 修改密钥。
     */
    public function modKey($id, array $data)
    {
        return parent::table('ay_api_key')->where("id=$id")->autoTime()->update($data);
    }

    /**
     * 删除密钥（同时清理其调用日志）。
     */
    public function delKey($id)
    {
        parent::table('ay_api_log')->where("key_id=$id")->delete();
        return parent::table('ay_api_key')->where("id=$id")->delete();
    }

    /**
     * 启用用户下拉列表。
     */
    public function getUsers()
    {
        return parent::table('ay_user')
            ->field('id,username,realname')
            ->where('status=1')
            ->order('id ASC')
            ->select();
    }

    /**
     * 调用日志列表（可按密钥过滤）。
     */
    public function getLogList($keyId = 0, $limit = 200)
    {
        $query = parent::table('ay_api_log')->order('id DESC')->limit($limit);
        if ($keyId) {
            $query->where("key_id=$keyId");
        }
        return $query->select();
    }

    /**
     * 生成密钥对（返回可直接入库的字段）。
     */
    public function generateKeyPair()
    {
        $accessKey = 'ak_' . strtolower($this->random(28));
        $secret = 'sk_' . strtolower($this->random(32));
        $salt = substr(md5(uniqid(mt_rand(), true)), 0, 8);
        return array(
            'access_key' => $accessKey,
            'secret' => $secret,
            'secret_hash' => md5($secret . $salt),
            'secret_salt' => $salt
        );
    }

    /**
     * 随机字符串（小写字母+数字）。
     */
    private function random($len)
    {
        $pool = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $out = '';
        for ($i = 0; $i < $len; $i ++) {
            $out .= $pool[mt_rand(0, strlen($pool) - 1)];
        }
        return $out;
    }
}
