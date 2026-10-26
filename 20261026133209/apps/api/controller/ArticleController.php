<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 * @author XingMeng
 * @email hnxsh@foxmail.com
 *   API文章接口控制器（只读部分）
 */
namespace app\api\controller;

use app\api\controller\ApiBaseController;
use app\home\controller\ParserController;

class ArticleController extends ApiBaseController
{

    // 文章列表
    public function list()
    {
        $acode = $this->currentAcode();
        $scode = request('scode');
        
        // 栏目权限校验（支持逗号多选）
        if ($scode) {
            foreach (explode(',', $scode) as $value) {
                $value = trim($value);
                if ($value) {
                    $this->checkSortPermission($value);
                }
            }
        }
        
        $num = request('num', 'int') ?: $this->config('pagesize');
        $keyword = request('keyword');
        $status = request('status');
        if ($status !== '0' && $status !== '1') {
            $status = null;
        }
        $order = $this->resolveOrder(request('order'));
        
        $data = $this->model->getListBySort($acode, $scode, $num, $order, $keyword, $status);
        $Parser = new ParserController();
        foreach ($data as $key => $value) {
            // 网页链接地址，便于直接访问内容
            $data[$key]->contentlink = $Parser->parserLink(2, $value->urlname, 'content', $value->scode, $value->sortfilename, $value->id, $value->filename);
        }
        
        // 输出数据
        if (request('page') <= PAGECOUNT) {
            json(1, $data);
        } else {
            json(0, '已经到底了！');
        }
    }

    // 文章详情
    public function detail()
    {
        $id = request('id', 'int');
        if (! $id) {
            json(1, '请求错误，传递的内容id有误！');
        }
        
        // 权限校验，返回内容所属区域
        $acode = $this->checkContentPermission($id);
        $data = $this->model->getDetail($id, $acode);
        if (! $data) {
            json(0, 'id为' . $id . '的内容已经不存在了！');
        }
        
        // 正文附件路径转绝对URL（先归一化已带本站域名的地址，避免重复拼接）
        $uploadDir = STATIC_DIR . '/upload/';
        $uploadUrl = get_http_url() . $uploadDir;
        $content = str_replace($uploadUrl, $uploadDir, (string) $data->content);
        $data->content = str_replace($uploadDir, $uploadUrl, $content);
        
        // 网页链接地址
        $Parser = new ParserController();
        $data->contentlink = $Parser->parserLink(2, $data->urlname, 'content', $data->scode, $data->sortfilename, $data->id, $data->filename);
        
        json(1, (array) $data);
    }

    // 排序条件解析（复用现有列表排序逻辑）
    private function resolveOrder($rorder)
    {
        if (! $rorder || ! preg_match('/^[\w\-,\s]+$/', $rorder)) {
            return 'a.istop DESC,a.isrecommend DESC,a.isheadline DESC,a.sorting ASC,a.date DESC,a.id DESC';
        }
        switch ($rorder) {
            case 'id':
                return 'a.id DESC,a.istop DESC,a.isrecommend DESC,a.isheadline DESC,a.sorting ASC,a.date DESC';
            case 'date':
                return 'a.date DESC,a.istop DESC,a.isrecommend DESC,a.isheadline DESC,a.sorting ASC,a.id DESC';
            case 'sorting':
                return 'a.sorting ASC,a.istop DESC,a.isrecommend DESC,a.isheadline DESC,a.date DESC,a.id DESC';
            case 'istop':
                return 'a.istop DESC,a.isrecommend DESC,a.isheadline DESC,a.sorting ASC,a.date DESC,a.id DESC';
            case 'isrecommend':
                return 'a.isrecommend DESC,a.istop DESC,a.isheadline DESC,a.sorting ASC,a.date DESC,a.id DESC';
            case 'isheadline':
                return 'a.isrecommend DESC,a.istop DESC,a.isheadline DESC,a.sorting ASC,a.date DESC,a.id DESC';
            case 'visits':
            case 'likes':
            case 'oppose':
                return $rorder . ' DESC,a.istop DESC,a.isrecommend DESC,a.isheadline DESC,a.sorting ASC,a.date DESC,a.id DESC';
            case 'random':
                return get_db_type() == 'mysql' ? 'RAND()' : 'RANDOM()';
            default:
                $orders = explode(',', $rorder);
                foreach ($orders as $k => $v) {
                    $orders[$k] = 'a.' . $v;
                }
                return implode(',', $orders) . ',a.istop DESC,a.isrecommend DESC,a.isheadline DESC,a.sorting ASC,a.date DESC,a.id DESC';
        }
    }

    // ========== 写入接口 ==========

    // 发布文章
    public function add()
    {
        $acode = $this->currentAcode();
        
        // 必填校验
        $scode = request('scode');
        $title = request('title');
        $content = request('content');
        if (! $scode || ! $title || ! $content) {
            json(0, '参数校验失败：scode/title/content 均为必填');
        }
        
        // 栏目权限校验（返回带 sortfilename/urlname 的栏目记录）
        $sort = $this->checkSortPermission($scode);
        
        // filename 规则校验（如果提供）
        $filename = trim(request('filename'), '/');
        if ($filename && ! preg_match('/^[a-zA-Z0-9\-_\/]+$/', $filename)) {
            json(0, '内容URL名称只允许字母、数字、横线、下划线组成');
        }
        
        // description 派生：空则从原始正文（绕过 filter 实体化）截取前150字
        $description = request('description');
        if (! $description) {
            $rawContent = isset($_POST['content']) ? $_POST['content'] : (isset($_GET['content']) ? $_GET['content'] : $content);
            $description = clear_html_blank(substr_both(strip_tags($rawContent), 0, 150));
        } else {
            $description = clear_html_blank($description);
        }
        
        // ico 派生：空则从原始正文提取第一张图（本站绝对URL归一化为相对路径）
        $ico = request('ico');
        if (! $ico && isset($rawContent) && preg_match('/<img\s+.*?src=\s?[\'|\"](.*?(\.gif|\.jpg|\.png|\.jpeg|\.webp))[\'|\"].*?[\/]?>/i', $rawContent, $srcs) && isset($srcs[1])) {
            $ico = $srcs[1];
        }
        $ico = $this->normalizeIco($ico);
        
        // tags 中文逗号转英文
        $tags = request('tags');
        if ($tags) {
            $tags = str_replace('，', ',', $tags);
        }
        
        $status = request('status', 'int');
        if ($status !== '0' && $status !== '1') {
            $status = 1; // 默认已发布
        }
        
        // 构造主表数据
        $data = array(
            'scode' => $scode,
            'subscode' => request('subscode') ?: '',
            'title' => $title,
            'titlecolor' => request('titlecolor') ?: '#333333',
            'subtitle' => request('subtitle') ?: '',
            'filename' => $filename ?: '',
            'author' => request('author') ?: '',
            'source' => request('source') ?: '',
            'outlink' => request('outlink') ?: '',
            'date' => request('date') ?: get_datetime(),
            'ico' => $ico ?: '',
            'pics' => request('pics') ?: '',
            'picstitle' => request('picstitle') ?: '',
            'content' => $content,
            'tags' => $tags ?: '',
            'enclosure' => request('enclosure') ?: '',
            'keywords' => request('keywords') ?: '',
            'description' => $description,
            'status' => $status,
            'istop' => request('istop', 'int') ? 1 : 0,
            'isrecommend' => request('isrecommend', 'int') ? 1 : 0,
            'isheadline' => request('isheadline', 'int') ? 1 : 0,
            'gid' => request('gid', 'int') ?: 0,
            'gtype' => request('gtype', 'int') ?: 4,
            'gnote' => request('gnote') ?: '',
            'create_user' => $this->keyName,
            'update_user' => $this->keyName
        );
        
        if (! $id = $this->model->addContent($data, $acode)) {
            json(0, '发布文章失败');
        }
        
        // 扩展字段处理：正则过滤 ext_* 并 upsert 到 ay_content_ext
        $ext = $this->collectExtFields();
        if ($ext) {
            $ext['contentid'] = $id;
            if (! $this->model->addContentExt($ext)) {
                $this->model->delContent($id, $acode);
                json(0, '发布文章失败：扩展字段写入异常');
            }
        }
        
        // 构造 contentlink 返回（使用栏目 urlname 与 sortfilename）
        $Parser = new ParserController();
        $contentlink = $Parser->parserLink(2, $sort->urlname, 'content', $scode, $sort->filename, $id, $filename);
        
        json(1, array('id' => $id, 'contentlink' => $contentlink));
    }

    // 修改文章（增量）
    public function mod()
    {
        $id = request('id', 'int');
        if (! $id) {
            json(0, '参数校验失败：缺少 id');
        }
        $acode = $this->checkContentPermission($id);
        
        // 收集主表字段（仅传入的）
        $updates = $this->collectMainFields();
        $updates['update_user'] = $this->keyName;
        unset($updates['create_user']);
        
        if (isset($updates['scode'])) {
            $this->checkSortPermission($updates['scode']);
        }
        if (isset($updates['filename']) && $updates['filename'] && ! preg_match('/^[a-zA-Z0-9\-_\/]+$/', $updates['filename'])) {
            json(0, '内容URL名称只允许字母、数字、横线、下划线组成');
        }
        if (isset($updates['content'])) {
            // 从原始正文（绕过 filter 实体化）做派生
            $rawContent = isset($_POST['content']) ? $_POST['content'] : (isset($_GET['content']) ? $_GET['content'] : '');
            // 仅在未传 description 时派生（显式传空串视为清空，不派生）
            if (! isset($updates['description'])) {
                $updates['description'] = clear_html_blank(substr_both(strip_tags($rawContent), 0, 150));
            }
            // 仅在未传 ico 时从正文提取第一张图（显式传空串视为清空，不派生）
            if (! isset($updates['ico']) && $rawContent && preg_match('/<img\s+.*?src=\s?[\'|\"](.*?(\.gif|\.jpg|\.png|\.jpeg|\.webp))[\'|\"].*?[\/]?>/i', $rawContent, $srcs) && isset($srcs[1])) {
                $updates['ico'] = $srcs[1];
            }
        }
        // 显式传入的 ico 为本站绝对URL时归一化为相对路径
        if (isset($updates['ico'])) {
            $updates['ico'] = $this->normalizeIco($updates['ico']);
        }
        
        // tags 中文逗号转英文
        if (isset($updates['tags']) && $updates['tags']) {
            $updates['tags'] = str_replace('，', ',', $updates['tags']);
        }
        
        if ($updates && ! $this->model->modContent($id, $updates, $acode)) {
            json(0, '修改文章失败');
        }
        
        // 扩展字段 upsert
        $ext = $this->collectExtFields();
        if ($ext) {
            // 先判断是否已有 ext 记录
            $exist = $this->model->findContentExt($id);
            if ($exist) {
                $this->model->modContentExt($id, $ext);
            } else {
                $ext['contentid'] = $id;
                $this->model->addContentExt($ext);
            }
        }
        
        json(1, array('id' => $id));
    }

    // 删除文章（支持逗号批量）
    public function del()
    {
        $rawIds = request('id');
        if (! $rawIds) {
            json(0, '参数校验失败：缺少 id');
        }
        $ids = array_filter(array_map('intval', explode(',', $rawIds)));
        if (! $ids) {
            json(0, '参数校验失败：id 格式错误');
        }
        
        // 逐一权限校验：所有 id 必须存在、在权限区域内、且属于同一区域
        $acode = null;
        foreach ($ids as $itemId) {
            $itemAcode = $this->model->getContentAcode($itemId);
            if (! $itemAcode) {
                json(0, 'id为' . $itemId . '的内容已经不存在了！');
            }
            if (! in_array($itemAcode, $this->acodes)) {
                json(0, '无权操作该资源');
            }
            if ($acode === null) {
                $acode = $itemAcode;
            } elseif ($acode !== $itemAcode) {
                json(0, '批量删除的文章必须属于同一区域');
            }
        }
        
        $deleted = 0;
        foreach ($ids as $itemId) {
            if ($this->model->delContent($itemId, $acode)) {
                $this->model->delContentExt($itemId);
                $deleted ++;
            }
        }
        
        json(1, array('deleted' => $deleted));
    }

    // ico 归一化：本站域名开头的绝对URL截取为相对路径，其余原样返回
    private function normalizeIco($ico)
    {
        if (! $ico) {
            return $ico;
        }
        $base = get_http_url();
        if (strpos($ico, $base . '/') === 0) {
            return substr($ico, strlen($base));
        }
        return $ico;
    }

    // 从 $_POST/$_GET 中收集主表允许字段（仅传入的）
    private function collectMainFields()
    {
        $allowed = array(
            'scode', 'subscode', 'title', 'titlecolor', 'subtitle', 'filename',
            'author', 'source', 'outlink', 'date', 'ico', 'pics', 'picstitle',
            'content', 'tags', 'enclosure', 'keywords', 'description',
            'sorting', 'status', 'istop', 'isrecommend', 'isheadline',
            'gid', 'gtype', 'gnote'
        );
        $data = array();
        foreach ($allowed as $key) {
            if (isset($_POST[$key]) || isset($_GET[$key])) {
                $data[$key] = request($key);
            }
        }
        return $data;
    }

    // 从请求中收集 ext_* 扩展字段（所有值经 request() 走 escape_string 转义）
    private function collectExtFields()
    {
        $ext = array();
        // 从 POST 先收集
        foreach ($_POST as $key => $value) {
            if (preg_match('/^ext_[\w\-]+$/', $key)) {
                $val = request($key);
                if ($val !== null && $val !== '') {
                    if (is_array($val)) {
                        $ext[$key] = implode(',', $val);
                    } else {
                        $ext[$key] = str_replace("\r\n", '<br>', $val);
                    }
                }
            }
        }
        // GET 补充（post 优先）
        foreach ($_GET as $key => $value) {
            if (preg_match('/^ext_[\w\-]+$/', $key) && ! isset($ext[$key])) {
                $val = request($key);
                if ($val !== null && $val !== '') {
                    if (is_array($val)) {
                        $ext[$key] = implode(',', $val);
                    } else {
                        $ext[$key] = str_replace("\r\n", '<br>', $val);
                    }
                }
            }
        }
        return $ext;
    }
}

