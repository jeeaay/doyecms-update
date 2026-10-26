<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 *   API缓存清理控制器：复用后台 IndexController 的清理口径
 */
namespace app\api\controller;

use app\api\controller\ApiBaseController;

class CacheController extends ApiBaseController
{

    // 清理缓存：scope=system（默认，删 complile/config/upgrade）| all（删整个 RUN_PATH）
    public function clear()
    {
        $scope = request('scope') ?: 'system';
        if ($scope === 'all') {
            $rs = path_delete(RUN_PATH);
        } elseif ($scope === 'system') {
            $rs = (path_delete(RUN_PATH . '/complile') && path_delete(RUN_PATH . '/config') && path_delete(RUN_PATH . '/upgrade'));
        } else {
            json(0, '参数校验失败：scope 仅支持 system/all');
        }
        
        if ($rs) {
            json(1, '清理缓存成功');
        } else {
            json(0, '清理缓存失败！');
        }
    }
}
