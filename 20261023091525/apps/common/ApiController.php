<?php
/*
 * @file            apps/common/ApiController.php
 * @description     API公共控制类
 * @author          jeay <wrjie@msn.cn>
 * @createTime      2025-06-10 09:07:07
 * @lastModified    2025-12-16 09:07:16
 * Copyright ©YourCompanyName All rights reserved
*/

namespace app\common;

use core\basic\Controller;
use core\basic\Config;
use app\api\model\ApiKeyModel;

class ApiController extends Controller
{

    /**
     * 多accessKey认证通过后注入的请求上下文
     * array('key_id'=>int,'key_name'=>string,'user_id'=>int,'acodes'=>array)
     */
    public static $context = null;

    public function __construct()
    {
        // 自动缓存基础信息
        cache_config();
        
        // 从配置文件读取cmsname参数来设置系统名称
        define("CMSNAME", $this->config("cmsname") ?: 'DoyeCMS');
        
        $this->checkApiAccess($this->config());
    }

    /**
     * API统一认证入口：携带accessKey时走多密钥认证，否则回退旧的全局appid/secret认证
     */
    public static function checkApiAccess($config)
    {
        if (! isset($config['api_open']) || ! $config['api_open']) {
            json(0, '系统尚未开启API功能，请到后台配置');
        }
        
        // 携带accessKey则走多密钥认证
        $accessKey = request('accessKey');
        if ($accessKey) {
            self::checkKeyAccess($config, $accessKey);
            return;
        }
        
        // 兼容旧的全局appid/secret认证
        self::checkAccess($config);
    }

    /**
     * 多accessKey认证：校验密钥状态、时间戳、签名、有效期及绑定用户
     */
    private static function checkKeyAccess($config, $accessKey)
    {
        // 获取参数
        if (! $timestamp = request('timestamp')) {
            json(0, '请求失败：未检查到timestamp参数');
        }
        if (! $signature = request('signature')) {
            json(0, '请求失败：未检查到signature参数');
        }
        
        // 查询密钥
        $model = new ApiKeyModel();
        $key = $model->getByKey($accessKey);
        if (! $key) {
            json(0, '请求失败：accessKey不存在');
        }
        if ($key->status != 1) {
            json(0, '请求失败：accessKey已停用');
        }
        
        // 验证时间戳，默认300秒内有效，可通过api_time_window配置调整
        $window = (isset($config['api_time_window']) && $config['api_time_window']) ? (int) $config['api_time_window'] : 300;
        if (abs(time() - $timestamp) > $window) {
            json(0, '请求失败：接口时间戳验证失败！');
        }
        
        // 验证签名
        if ($signature != md5(md5($accessKey . $key->secret . $timestamp))) {
            json(0, '请求失败：接口签名信息错误！');
        }
        
        // 验证有效期
        if ($key->expire_time && strtotime($key->expire_time) && strtotime($key->expire_time) < time()) {
            json(0, '请求失败：accessKey已过期');
        }
        
        // 验证绑定的后台用户
        if ($key->user_id) {
            $user = $model->getUser($key->user_id);
            if (! $user || $user->status != 1) {
                json(0, '请求失败：accessKey绑定的后台用户不可用');
            }
        }
        
        // 注入请求上下文，供后续业务控制器使用
        self::$context = array(
            'key_id' => $key->id,
            'key_name' => $key->name,
            'user_id' => $key->user_id,
            'acodes' => $key->acodes ? explode(',', $key->acodes) : array()
        );
        
        // 累加调用次数并记录最近调用时间
        $model->incrCall($key->id);
        
        // 认证通过，注册调用日志（响应结束时落库，记录业务结果与耗时）
        self::registerCallLog($key);
    }

    /**
     * 注册调用日志：认证通过后开始捕获响应内容，
     * 在请求结束时解析业务结果并写入 ay_api_log。
     *
     * @param object $key 密钥记录
     */
    private static function registerCallLog($key)
    {
        ob_start();
        register_shutdown_function(function () use ($key) {
            $body = '';
            if (ob_get_level() > 0) {
                $body = (string) ob_get_contents();
                ob_end_flush();
            }
            self::writeCallLog($key, $body);
        });
    }

    /**
     * 写入调用日志（日志失败不影响接口响应）。
     *
     * @param object $key 密钥记录
     * @param string $body 响应内容
     */
    private static function writeCallLog($key, $body)
    {
        try {
            $model = new ApiKeyModel();
            $model->addLog(array(
                'key_id' => $key->id,
                'key_name' => $key->name,
                'uri' => self::clipText(self::resolveUri(), 255),
                'method' => isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '',
                'user_ip' => get_user_ip(),
                'result' => self::resolveResult($body),
                'cost' => (int) round((microtime(true) - START_TIME) * 1000),
                'create_time' => get_datetime()
            ));
        } catch (Throwable $e) {
            // 日志写入失败时静默，避免影响接口返回
        }
    }

    /**
     * 从响应内容解析业务结果。
     *
     * @param string $body 响应内容
     * @return string
     */
    private static function resolveResult($body)
    {
        $decoded = json_decode($body, true);
        if (is_array($decoded) && array_key_exists('code', $decoded)) {
            if ($decoded['code']) {
                return 'success';
            }
            $data = isset($decoded['data']) ? $decoded['data'] : '';
            $message = is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE);
            return self::clipText('fail: ' . $message, 250);
        }
        $body = trim($body);
        if ($body === '') {
            return 'empty';
        }
        return self::clipText('non-json: ' . $body, 250);
    }

    /**
     * 解析请求接口地址（仅保留路径与路由参数，避免签名等敏感参数入日志）。
     *
     * @return string
     */
    private static function resolveUri()
    {
        $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        $path = parse_url($uri, PHP_URL_PATH);
        $query = parse_url($uri, PHP_URL_QUERY);
        if ($path === null || $path === false || $path === '') {
            return $uri;
        }
        $params = array();
        if ($query) {
            parse_str($query, $parsed);
            foreach (array('p', 'm', 'c', 'f') as $name) {
                if (isset($parsed[$name])) {
                    // 仅保留路由安全字符，防止日志展示时注入
                    $params[] = $name . '=' . preg_replace('/[^\w\-\/\.]/', '', (string) $parsed[$name]);
                }
            }
        }
        return $path . ($params ? '?' . implode('&', $params) : '');
    }

    /**
     * 截断文本到指定长度（优先按字符截断，避免中文截半）。
     *
     * @param string $text 文本
     * @param int $length 最大长度
     * @return string
     */
    private static function clipText($text, $length)
    {
        $text = (string) $text;
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $length, 'UTF-8');
        }
        return substr($text, 0, $length);
    }

    /**
     * 客户端发起请求必须包含appid、timestamp、signature三个参数;
     * signature通过appid、secret、timestamp连接为一个字符串,然后进行双层md5加密生成;
     */
    public static function checkAccess($config)
    {
        if (! isset($config['api_open']) || ! $config['api_open']) {
            json(0, '系统尚未开启API功能，请到后台配置');
        }
        
        // 验证总开关
        if ($config['api_auth']) {
            
            // 判断用户
            if (! $config['api_appid']) {
                json(0, '请求失败：管理后台接口认证用户配置有误');
            }
            
            // 判断密钥
            if (! $config['api_secret']) {
                json(0, '请求失败：管理后台接口认证密钥配置有误');
            }
            
            // 获取参数
            if (! $appid = request('appid')) {
                json(0, '请求失败：未检查到appid参数');
            }
            if (! $timestamp = request('timestamp')) {
                json(0, '请求失败：未检查到timestamp参数');
            }
            if (! $signature = request('signature')) {
                json(0, '请求失败：未检查到signature参数');
            }
            
            // 验证时间戳
            if (strpos($_SERVER['HTTP_REFERER'], get_http_url()) === false && time() - $timestamp > 15) { // 请求时间戳认证，不得超过15秒
                json(0, '请求失败：接口时间戳验证失败！');
            }
            
            // 验证签名
            if ($signature != md5(md5($config['api_appid'] . $config['api_secret'] . $timestamp))) {
                error('请求失败：接口签名信息错误！');
            }
        }
    }
}