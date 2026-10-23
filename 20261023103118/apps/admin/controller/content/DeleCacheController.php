<?php
/**
 * @author xsh
 * @email hnxsh@foxmail.com
 * @date 2021年10月31日
 *
 */
namespace app\admin\controller\content;

use core\basic\Controller;
use app\home\controller\GetPageController;
use core\basic\Config;

class DeleCacheController extends GetPageController
{

    public function index($type = null, $data = null)
    {
        if ($type || ! ! $type = get('type', 'int')) {
                        
            // 设置基础信息
            $this->setinfo();
            
            // 执行更新过程
            switch ($type) {
                case '1':
                    $this->deleIndex();
					$this->deleSort("0");
                    json(1, '更新更新首页和栏目成功');
                    break;
                case '2':
                    $this->deleSortAll("0");
                    json(1, '更新全部栏目分页成功');
                    break;
				case '3':
                    $this->deleContont($data);
                    json(1, '更新内容成功');
                    break;
                default:
                    json(0, '传递参数错误');
            }
        } else {
            $sort_model = model('admin.content.ContentSort');
            $sort_tree = $sort_model->getSelect();
            $this->assign('sort_select', $this->makeSortSelect($sort_tree));
            $this->assign('sort_select2', $this->makeSortSelect($sort_tree, true));
            $this->display('content/delecache.html');
        }
    }

    // 删除首页缓存
    private function deleIndex()
    {
        $path = '/';
		$lg = cookie('lg');
		$wap = '';
		$cacheFile = RUN_PATH . '/cache/' . md5(get_http_url() . $path . $lg . $wap) . '.html';
		unlink($cacheFile);
		if (Config::get('open_wap')){
		$wap = 'wap';
		$cacheFilewap = RUN_PATH . '/cache/' . md5(get_http_url() . $path . $lg . $wap) . '.html';
		unlink($cacheFilewap);
		}
    }

    // 删除栏目首页缓存
    private function deleSort($scode = null)
    {
		$lg = cookie('lg');
		$wap = '';
        $scode = $scode ?: get('scode', 'var');
        if (! $scode) {
            $scodes = $this->model->getScodes('1,2');
        } else {
            $scodes = $this->model->getSubScodes($scode);
        }
        
        $err = '';
        foreach ($scodes as $value) {
            $sort = $this->model->getSort($value);
            if ($sort) {
                if ($sort->type == 1) {
					$link = $this->parser->parserLink($sort->type, $sort->urlname, 'list', $sort->scode, $sort->filename, '', '');
					$cacheFile = RUN_PATH . '/cache/' . md5(get_http_url() . $link . $lg . $wap) . '.html';
					unlink($cacheFile);
					if (Config::get('open_wap')){
							$wap = 'wap';
							$cacheFilewap = RUN_PATH . '/cache/' . md5(get_http_url() . $link . $lg . $wap) . '.html';
							unlink($cacheFilewap);
						}
                } else {
                    $pagelink = $this->parser->parserLink($sort->type, $sort->urlname, 'list', $sort->scode, $sort->filename, '', '');
                    $page = 10;
                    for ($i = 1; $i <= $page; $i ++) {
                        if ($i > 1) {
                            $path = rtrim($pagelink, '/') . '_' . $i . '/';
                        } else {
                            $path = $pagelink;
                        }						
						$cacheFile = RUN_PATH . '/cache/' . md5(get_http_url() . $path . $lg . $wap) . '.html';
						if (Config::get('open_wap')){
							$wap = 'wap';
							$cacheFilewap = RUN_PATH . '/cache/' . md5(get_http_url() . $path . $lg . $wap) . '.html';
							unlink($cacheFilewap);
						}
						unlink($cacheFile);
                    }
                }
            }
        }
    }
	// 删除全部栏目缓存
	private function deleSortAll($scode = null)
    {
		$lg = cookie('lg');
		$wap = '';
        $scode = $scode ?: get('scode', 'var');
        if (! $scode) {
            $scodes = $this->model->getScodes('1,2');
        } else {
            $scodes = $this->model->getSubScodes($scode);
        }
        
        $err = '';
        foreach ($scodes as $value) {
            $sort = $this->model->getSort($value);
            if ($sort) {
                if ($sort->type == 1) {
					$link = $this->parser->parserLink($sort->type, $sort->urlname, 'list', $sort->scode, $sort->filename, '', '');
					$cacheFile = RUN_PATH . '/cache/' . md5(get_http_url() . $link . $lg . $wap) . '.html';
					unlink($cacheFile);
					if (Config::get('open_wap')){
							$wap = 'wap';
							$cacheFilewap = RUN_PATH . '/cache/' . md5(get_http_url() . $link . $lg . $wap) . '.html';
							unlink($cacheFilewap);
						}
                } else {
                    $pagelink = $this->parser->parserLink($sort->type, $sort->urlname, 'list', $sort->scode, $sort->filename, '', '');
                    $page = 5000;
					$jishu = 1;
                    for ($i = 2; $i <= $page; $i ++) {
                        if ($i > 1) {
                            $path = rtrim($pagelink, '/') . '_' . $i . '/';
                        } else {
                            $path = $pagelink;
                        }
						
						$cacheFile = RUN_PATH . '/cache/' . md5(get_http_url() . $path . $lg . $wap) . '.html';
						if(!file_exists($cacheFile)){
							$jishu ++;
							if($jishu > 100){
							break;
							}
						}
						if (Config::get('open_wap')){
							$wap = 'wap';
							$cacheFilewap = RUN_PATH . '/cache/' . md5(get_http_url() . $path . $lg . $wap) . '.html';
							unlink($cacheFilewap);
						}
						unlink($cacheFile);
                    }
                }
            }
        }
    }


    // 删除详情页面缓存
    private function deleContont()
    {		$lg = cookie('lg');
			$wap = '';
		    $idzuixiao = get('idzuixiao', 'var');
			$idzuida = get('idzuida', 'var');
			for($i=$idzuixiao;$i<=$idzuida;$i++){
			$data = $this->model->getContent($i);
            if ($data) {
                $path = $this->parser->parserLink($data->type, $data->urlname, 'content', $data->scode, $data->sortfilename, $data->id, $data->filename);
				$cacheFile = RUN_PATH . '/cache/' . md5(get_http_url() . $path . $lg . $wap) . '.html';
				unlink($cacheFile);
				if (Config::get('open_wap')){
					$wap = 'wap';
					$cacheFilewap = RUN_PATH . '/cache/' . md5(get_http_url() . $path . $lg . $wap) . '.html';
					unlink($cacheFilewap);
				}
            }	
			}
    }

    // 更新内容栏目下拉选择
    private function makeSortSelect($tree, $ext_about = false)
    {
        $list_html = '';
        foreach ($tree as $value) {
            if (get('scode') != $value->scode) { // 不显示本身，避免出现自身为自己的父节点
                if (($ext_about && $value->type == 1) || $value->outlink != '') {
                    $list_html .= "<option value='{$value->scode}' disabled='disabled'>{$this->blank}{$value->name}</option>";
                } else {
                    $list_html .= "<option value='{$value->scode}' >{$this->blank}{$value->name}</option>";
                }
            }
            // 子菜单处理
            if ($value->son) {
                $this->blank .= '　　';
                $list_html .= $this->makeSortSelect($value->son, $ext_about);
            }
        }
        // 循环完后回归位置
        $this->blank = substr($this->blank, 0, - 6);
        return $list_html;
    }

    // 设置公共信息
    private function setinfo()
    {
        // 设置前台模板路径，避免后端调用问题
        if (($tpl_dir = Config::get('tpl_dir')) && array_key_exists('home', $tpl_dir)) {
            $this->assign('tplpath', ROOT_PATH . $tpl_dir['home']);
        } else {
            $this->assign('tplpath', APP_PATH . '/home/view');
        }
        // 定义当前操作为更新静态，后期动作判断
        define('DeleCache', true);
    }
    // CDN缓存刷新
    public function cdnRefresh()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json(0, '请求方法错误');
            return;
        }
        
        $urls = post('urls');
        $ftype = post('ftype', 'int') ?: 1;
        
        if (empty($urls)) {
            json(0, '请输入需要刷新的URL');
            return;
        }
        
        // 获取CDN配置
        $access_key_id = Config::get('AliId');
        $access_key_secret = Config::get('AliSecret');
        
        if (empty($access_key_id) || empty($access_key_secret)) {
            json(0, 'CDN配置信息不完整，请先在系统配置中设置阿里云Access Key');
            return;
        }
        
        // 处理多个URL
        $url_array = explode("\n", $urls);
        $success_count = 0;
        $error_messages = [];
        
        foreach ($url_array as $url) {
            $url = trim($url);
            if (empty($url)) continue;
            
            $result = $this->refreshCdnCache($url, $ftype, $access_key_id, $access_key_secret);
            if ($result['success']) {
                $success_count++;
            } else {
                $error_messages[] = $url . ': ' . $result['message'];
            }
        }
        
        if ($success_count > 0) {
            $message = "成功刷新 {$success_count} 个URL";
            if (!empty($error_messages)) {
                $message .= "，失败：" . implode('; ', $error_messages);
            }
            json(1, $message);
        } else {
            json(0, '刷新失败：' . implode('; ', $error_messages));
        }
    }
    // CDN缓存刷新核心方法
    private function refreshCdnCache($url, $ftype, $access_key_id, $access_key_secret)
    {
        try {
            $data = [];
            $data['Action'] = 'RefreshObjectCaches';
            $data['ObjectPath'] = $url;
            if ($ftype == 2) {
                $data['ObjectType'] = 'Directory';
            }
            
            $req_url = $this->composeCdnUrl($data, $access_key_id, $access_key_secret);
            $res = @file_get_contents($req_url);
            
            if (empty($res)) {
                return ['success' => false, 'message' => '连接CDN服务失败'];
            }
            
            $res = json_decode($res, true);
            if (isset($res['RefreshTaskId']) && !isset($res['Code'])) {
                return ['success' => true, 'message' => '刷新成功，任务ID：' . $res['RefreshTaskId']];
            } else {
                return ['success' => false, 'message' => isset($res['Code']) ? $res['Code'] : '未知错误'];
            }
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    // 组装CDN请求URL
    private function composeCdnUrl($user_params, $access_key_id, $access_key_secret)
    {
        date_default_timezone_set("UTC");
        $timestamp = date("Y-m-d\TH:i:s\Z");
        $parameters = [
            'Format' => 'JSON',
            'Version' => '2018-05-10',
            'AccessKeyId' => $access_key_id,
            'SignatureVersion' => '1.0',
            'SignatureMethod' => 'HMAC-SHA1',
            'SignatureNonce' => $this->generateGuid(),
            'Timestamp' => $timestamp
        ];
        $parameters = array_merge($parameters, $user_params);
        $parameters['Signature'] = $this->computeSignature($parameters, $access_key_secret);
        $url = 'https://cdn.aliyuncs.com/?' . http_build_query($parameters);
        return $url;
    }
    
    // 计算签名
    private function computeSignature($parameters, $access_key_secret)
    {
        ksort($parameters);
        $canonicalizedQueryString = '';
        foreach ($parameters as $k => $v) {
            $canonicalizedQueryString .= '&' . $this->percentEncode($k) . '=' . $this->percentEncode($v);
        }
        $stringToSign = 'GET&%2F&' . $this->percentEncode(ltrim($canonicalizedQueryString, '&'));
        $h = hash_hmac('sha1', $stringToSign, $access_key_secret . "&", true);
        return base64_encode($h);
    }
    
    // URL编码
    private function percentEncode($str = null)
    {
        // utf8_encode 已于 PHP 8.2 弃用，使用 mb_convert_encoding 保持原有 ISO-8859-1 -> UTF-8 转换行为
        $str = urlencode(mb_convert_encoding((string)$str, 'UTF-8', 'ISO-8859-1'));
        $str = str_replace('%7E', '~', $str);
        return $str;
    }
    
    // 生成GUID
    private function generateGuid()
    {
        mt_srand((float)microtime() * 10000);
        $charid = strtoupper(md5(uniqid(rand(), true)));
        $hyphen = chr(45); // "-"
        $uuid = substr($charid, 0, 8) . $hyphen
                . substr($charid, 8, 4) . $hyphen
                . substr($charid, 12, 4) . $hyphen
                . substr($charid, 16, 4) . $hyphen
                . substr($charid, 20, 12);
        return $uuid;
    }
}