<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 *   API站点信息控制器
 */
namespace app\api\controller;

use app\api\controller\ApiBaseController;
use app\admin\model\content\SiteModel;
use core\basic\Config;

class SiteController extends ApiBaseController
{

    // 站点信息：域名/时区/服务器时间/上传目录/模板主题/接口版本
    public function info()
    {
        // 当前区域配置的主题及模板目录可用性，便于外部排查模板读取错误
        $site = (new SiteModel())->getByAcode($this->currentAcode());
        $theme = ($site && ! empty($site->theme)) ? basename($site->theme) : 'default';
        $tpl_dir = Config::get('tpl_dir');
        $tpl_base = '/' . trim(is_array($tpl_dir) ? current($tpl_dir) : '/template', "/\\");
        $themes = dir_list(ROOT_PATH . $tpl_base);
        
        json(1, array(
            'site_url' => get_http_url(),
            'timezone' => date_default_timezone_get(),
            'server_time' => get_datetime(),
            'timestamp' => time(),
            'upload_root' => STATIC_DIR . '/upload/',
            'theme' => $theme,
            'template_dir' => $tpl_base,
            'theme_exists' => in_array($theme, $themes),
            'themes' => $themes,
            'api_version' => '1.1'
        ));
    }
}
