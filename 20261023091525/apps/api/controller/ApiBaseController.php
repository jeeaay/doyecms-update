<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 * @author XingMeng
 * @email hnxsh@foxmail.com
 *   API业务基类：读取认证上下文并提供统一的区域/栏目/内容权限校验
 */
namespace app\api\controller;

use core\basic\Controller;
use app\common\ApiController;
use app\api\model\ArticleModel;

abstract class ApiBaseController extends Controller
{

    // 当前密钥id
    protected $keyId = 0;

    // 当前密钥名称（用于内容来源区分）
    protected $keyName = 'api';

    // 绑定的后台用户id
    protected $userId = 0;

    // 允许访问的区域列表
    protected $acodes = array();

    // 数据模型
    protected $model;

    public function __construct()
    {
        $this->model = new ArticleModel();
        
        $ctx = ApiController::$context;
        if ($ctx) {
            $this->keyId = isset($ctx['key_id']) ? $ctx['key_id'] : 0;
            $this->keyName = (isset($ctx['key_name']) && $ctx['key_name']) ? $ctx['key_name'] : 'api';
            $this->userId = isset($ctx['user_id']) ? $ctx['user_id'] : 0;
            $this->acodes = ! empty($ctx['acodes']) ? $ctx['acodes'] : array(
                get_default_lg()
            );
        } else {
            // 兼容旧全局认证：无上下文时默认使用系统语言区域
            $this->acodes = array(
                get_default_lg()
            );
        }
    }

    /**
     * 当前请求生效的区域
     * 入参优先（需在权限内），否则取密钥默认区域
     */
    protected function currentAcode()
    {
        $acode = request('acode');
        if ($acode) {
            if (! in_array($acode, $this->acodes)) {
                json(0, '无权操作该资源');
            }
            return $acode;
        }
        return current($this->acodes);
    }

    /**
     * 校验栏目(分类)是否在权限范围内，返回栏目记录
     */
    protected function checkSortPermission($scode)
    {
        if (! $scode) {
            json(0, '请求失败：缺少scode参数');
        }
        $sort = $this->model->getSort($scode);
        if (! $sort || ! in_array($sort->acode, $this->acodes)) {
            json(0, '无权操作该资源');
        }
        return $sort;
    }

    /**
     * 校验内容是否在权限范围内，返回内容所属区域
     */
    protected function checkContentPermission($id)
    {
        if (! $id) {
            json(0, '请求失败：缺少id参数');
        }
        $acode = $this->model->getContentAcode($id);
        if (! $acode) {
            json(0, 'id为' . $id . '的内容已经不存在了！');
        }
        if (! in_array($acode, $this->acodes)) {
            json(0, '无权操作该资源');
        }
        return $acode;
    }
}
