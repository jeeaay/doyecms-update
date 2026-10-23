<?php
/**
 * API 密钥管理控制器
 * 动作：index/add/mod/del/status/log（与 ay_menu_action M200 注册一致）
 * secret 仅在创建成功后展示一次，列表与编辑页永不回显。
 */
namespace app\admin\controller\system;

use app\admin\model\system\ApiKeyModel;
use core\basic\Controller;

class ApiKeyController extends Controller
{
    private $model;

    public function __construct()
    {
        $this->model = new ApiKeyModel();
        $this->model->ensureStorage();
    }

    /**
     * 密钥列表 + 新增表单 + 调用日志页签。
     */
    public function index()
    {
        $this->assign('list', true);
        $keyword = trim((string) get('keyword'));
        $this->assign('keyword', $keyword);

        $list = $this->model->getList($keyword);
        foreach ($list as $item) {
            $item->display_key = $this->maskKey($item->access_key);
        }
        $this->assign('keys', $list);
        $this->assign('users', $this->model->getUsers());
        $this->assign('logs', $this->model->getLogList());

        // 创建成功后的一次性 secret 展示
        $created = session('apikey_created');
        if ($created) {
            session('apikey_created', '');
            $this->assign('created', $created);
        }

        $this->display('system/apikey.html');
    }

    /**
     * 新增密钥：生成 ak_/sk_，secret 通过 session 传递仅展示一次。
     */
    public function add()
    {
        if (! $_POST) {
            error('请求方式错误！', -1);
        }

        $name = $this->requireText(post('name'), '密钥名称不能为空！', -1);
        if ($this->model->checkKey("name='" . escape_string($name) . "'")) {
            alert_back('密钥名称已存在！');
        }

        $pair = $this->model->generateKeyPair();
        $data = array(
            'name' => $name,
            'access_key' => $pair['access_key'],
            'secret' => $pair['secret'],
            'secret_hash' => $pair['secret_hash'],
            'secret_salt' => $pair['secret_salt'],
            'user_id' => post('user_id', 'int') ?: 0,
            'acodes' => $this->normalizeAcodes(post('acodes')),
            'status' => post('status', 'int') ? '1' : '0',
            'expire_time' => $this->normalizeExpireTime(post('expire_time')),
            'remark' => trim((string) post('remark')),
            'create_user' => session('username'),
            'update_user' => session('username')
        );

        if ($this->model->addKey($data)) {
            $this->log('新增API密钥成功：' . $name);
            session('apikey_created', array(
                'name' => $name,
                'access_key' => $pair['access_key'],
                'secret' => $pair['secret']
            ));
            location(url('/admin/ApiKey/index', false));
        }

        error('新增失败！', -1);
    }

    /**
     * 编辑密钥（基本信息，不含 secret）。
     */
    public function mod()
    {
        if (! $id = get('id', 'int')) {
            error('传递的参数值错误！', -1);
        }

        if ($_POST) {
            $name = $this->requireText(post('name'), '密钥名称不能为空！', -1);
            $exists = $this->model->checkKey("name='" . escape_string($name) . "'");
            if ($exists && $exists->id != $id) {
                alert_back('密钥名称已存在！');
            }

            $data = array(
                'name' => $name,
                'user_id' => post('user_id', 'int') ?: 0,
                'acodes' => $this->normalizeAcodes(post('acodes')),
                'status' => post('status', 'int') ? '1' : '0',
                'expire_time' => $this->normalizeExpireTime(post('expire_time')),
                'remark' => trim((string) post('remark')),
                'update_user' => session('username')
            );

            if ($this->model->modKey($id, $data)) {
                $this->log('修改API密钥成功：' . $name);
                success('修改成功！', url('/admin/ApiKey/index'));
            }
            location(-1);
        }

        $key = $this->model->getKey($id);
        if (! $key) {
            error('编辑的密钥已经不存在！', -1);
        }
        $key->display_key = $this->maskKey($key->access_key);

        $this->assign('mod', true);
        $this->assign('key', $key);
        $this->assign('users', $this->model->getUsers());
        $this->display('system/apikey.html');
    }

    /**
     * 删除密钥。
     */
    public function del()
    {
        if (! $id = get('id', 'int')) {
            error('传递的参数值错误！', -1);
        }

        $key = $this->model->getKey($id);
        if ($this->model->delKey($id)) {
            $this->log('删除API密钥成功：' . ($key ? $key->name : $id));
            success('删除成功！', -1);
        }

        error('删除失败！', -1);
    }

    /**
     * 切换启用/停用状态。
     */
    public function status()
    {
        if (! $id = get('id', 'int')) {
            error('传递的参数值错误！', -1);
        }

        $value = get('value', 'var') ? '1' : '0';
        $data = array(
            'status' => $value,
            'update_user' => session('username')
        );
        if ($this->model->modKey($id, $data)) {
            $this->log('切换API密钥状态成功：' . $id);
            location(-1);
        }

        alert_back('修改失败！');
    }

    /**
     * 调用日志页（支持按密钥过滤）。
     * 说明：父类 Controller::log() 为 final protected（操作日志写入），
     * 子类不可定义同名动作方法，URL 动作 log 由 __call 兜底转发至本方法。
     */
    private function logPage()
    {
        $this->assign('logpage', true);
        $keyId = get('keyid', 'int') ?: 0;
        $this->assign('keyid', $keyId);
        $this->assign('logs', $this->model->getLogList($keyId));
        $this->assign('keys', $this->model->getList());
        $this->display('system/apikey.html');
    }

    /**
     * 动作兜底：框架分发 URL 动作 log 时命中父类 final 方法，
     * 外部调用受保护方法自动触发本魔术方法，转发到日志页实现。
     */
    public function __call($name, $arguments)
    {
        if ($name === 'log') {
            $this->logPage();
            return null;
        }
        error('404 Not Found' . $name);
    }

    /**
     * accessKey 脱敏：保留前缀与前 8 位。
     */
    private function maskKey($accessKey)
    {
        $accessKey = (string) $accessKey;
        if (strlen($accessKey) <= 11) {
            return $accessKey;
        }
        return substr($accessKey, 0, 11) . '****';
    }

    /**
     * 区域码规范化：小写、逗号分隔、去空片段。
     */
    private function normalizeAcodes($acodes)
    {
        $acodes = trim((string) $acodes);
        if ($acodes === '') {
            return 'cn';
        }
        $items = explode(',', $acodes);
        $clean = array();
        foreach ($items as $item) {
            $item = strtolower(trim($item));
            if ($item !== '' && ! in_array($item, $clean)) {
                $clean[] = $item;
            }
        }
        return $clean ? implode(',', $clean) : 'cn';
    }

    /**
     * 过期时间规范化（空=长期有效）。
     */
    private function normalizeExpireTime($expireTime)
    {
        $expireTime = trim((string) $expireTime);
        if ($expireTime === '') {
            return '';
        }
        $timestamp = strtotime($expireTime);
        if ($timestamp === false) {
            alert_back('过期时间格式不正确！');
        }
        return date('Y-m-d H:i:s', $timestamp);
    }

    /**
     * 必填文本校验。
     */
    private function requireText($value, $message, $back = -1)
    {
        $value = trim((string) $value);
        if ($value === '') {
            alert_back($message);
        }
        return $value;
    }
}
