<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 *   API站点信息控制器
 */
namespace app\api\controller;

use app\api\controller\ApiBaseController;

class SiteController extends ApiBaseController
{

    // 站点信息：域名/时区/服务器时间/上传目录/接口版本
    public function info()
    {
        json(1, array(
            'site_url' => get_http_url(),
            'timezone' => date_default_timezone_get(),
            'server_time' => get_datetime(),
            'timestamp' => time(),
            'upload_root' => STATIC_DIR . '/upload/',
            'api_version' => '1.1'
        ));
    }
}
