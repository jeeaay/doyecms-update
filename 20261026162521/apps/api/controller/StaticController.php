<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 *   API静态生成控制器：同步执行，复用后台 StaticService
 */
namespace app\api\controller;

use app\api\controller\ApiBaseController;
use app\admin\model\system\StaticService;

class StaticController extends ApiBaseController
{

    // 静态生成（同步）：scope=all|home|sort|content
    public function generate()
    {
        $scope = request('scope') ?: 'all';
        if (! in_array($scope, array(
            'all',
            'home',
            'sort',
            'content'
        ))) {
            json(0, '参数校验失败：scope 仅支持 all/home/sort/content');
        }
        
        // 构造任务清单（sort/content 需做权限校验）
        $tasks = array();
        switch ($scope) {
            case 'home':
                $tasks[] = array(
                    'type' => 'index'
                );
                break;
            case 'sort':
                $scode = request('scode');
                if (! $scode) {
                    json(0, '参数校验失败：scope=sort 时缺少 scode');
                }
                $this->checkSortPermission($scode);
                $tasks[] = array(
                    'type' => 'sort',
                    'scode' => $scode
                );
                break;
            case 'content':
                $ids = array_filter(array_map('intval', explode(',', request('ids'))));
                if (! $ids) {
                    json(0, '参数校验失败：scope=content 时缺少 ids');
                }
                foreach ($ids as $id) {
                    $this->checkContentPermission($id);
                    $tasks[] = array(
                        'type' => 'content',
                        'id' => $id
                    );
                }
                break;
            case 'all':
                $tasks[] = array(
                    'type' => 'index'
                );
                break;
        }
        
        set_time_limit(0);
        
        try {
            // 显式传入区域，避免API无会话上下文时主题回落为default导致模板路径错误
            $service = new StaticService($this->currentAcode());
        } catch (\Exception $e) {
            json(0, $e->getMessage());
        }
        
        // scope=all 时展开全站任务；scope=sort 时补充该栏目内容任务
        if ($scope === 'all') {
            foreach ($service->getAllScodes() as $scode) {
                $tasks[] = array(
                    'type' => 'sort',
                    'scode' => $scode
                );
                foreach ($service->getContentIds($scode) as $id) {
                    $tasks[] = array(
                        'type' => 'content',
                        'id' => $id
                    );
                }
            }
        } elseif ($scope === 'sort') {
            foreach ($service->getContentIds($tasks[0]['scode']) as $id) {
                $tasks[] = array(
                    'type' => 'content',
                    'id' => $id
                );
            }
        }
        
        $ok = 0;
        $failed = 0;
        $errors = array();
        foreach ($tasks as $item) {
            try {
                $service->generateFromPlanItem($item);
                $ok ++;
            } catch (\Exception $e) {
                $failed ++;
                if (count($errors) < 20) {
                    $errors[] = array(
                        'item' => $item,
                        'error' => $e->getMessage()
                    );
                }
            }
        }
        
        json(1, array(
            'total' => count($tasks),
            'ok' => $ok,
            'failed' => $failed,
            'errors' => $errors,
            'time' => get_datetime()
        ));
    }
}
