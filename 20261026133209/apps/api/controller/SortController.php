<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 * @author XingMeng
 * @email hnxsh@foxmail.com
 *   API栏目接口控制器
 */
namespace app\api\controller;

use app\api\controller\ApiBaseController;

class SortController extends ApiBaseController
{

    // 栏目列表（树形结构）
    public function list()
    {
        $acode = $this->currentAcode();
        $scode = request('scode');
        
        // 指定栏目时校验其归属权限
        if ($scode) {
            $this->checkSortPermission($scode);
        }
        
        // status=all 时返回含禁用状态的全部栏目
        $status = request('status') === 'all' ? 'all' : '1';
        
        $data = $this->model->getSortTree($acode, $scode, $status);
        json(1, $data);
    }
}
