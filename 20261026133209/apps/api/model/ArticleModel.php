<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 * @author XingMeng
 * @email hnxsh@foxmail.com
 *   API文章模型类（所有区域相关操作均显式传入acode，不依赖session）
 */
namespace app\api\model;

use core\basic\Model;

class ArticleModel extends Model
{

    // 存储分类及子编码
    protected $scodes = array();

    // 栏目查询（含完整字段：filename/mcode/urlname，用于权限判定与 contentlink 构造）
    public function getSort($scode)
    {
        $join = array(
            'ay_model m',
            's.mcode=m.mcode',
            'LEFT'
        );
        return parent::table('ay_content_sort s')->field('s.scode,s.pcode,s.name,s.mcode,s.acode,s.filename,m.urlname,m.type')
            ->where("s.scode='" . escape_string($scode) . "'")
            ->join($join)
            ->find();
    }

    // 栏目树（仅限权限内区域，指定scode时返回其子级；$status='all' 时含禁用栏目）
    public function getSortTree($acode, $scode = '', $status = '1')
    {
        $fields = array(
            'a.scode',
            'a.pcode',
            'a.name',
            'a.mcode',
            'a.outlink',
            'a.filename',
            'a.sorting',
            'a.status',
            'b.type',
            'b.urlname'
        );
        $join = array(
            'ay_model b',
            'a.mcode=b.mcode',
            'LEFT'
        );
        $model = parent::table('ay_content_sort a')->field($fields)
            ->where("a.acode='" . escape_string($acode) . "'")
            ->join($join);
        if ($status !== 'all') {
            $model->where('a.status=1');
        }
        $rows = $model->order('a.pcode,a.sorting,a.id')
            ->select();
        return get_tree($rows, $scode ? $scode : 0, 'scode', 'pcode');
    }

    // 内容所属区域（用于权限判定）
    public function getContentAcode($id)
    {
        return parent::table('ay_content')->where("id='" . escape_string($id) . "'")->value('acode');
    }

    // 文章列表（按栏目及子栏目，显式指定区域）
    public function getListBySort($acode, $scode, $num, $order, $keyword = null, $status = null)
    {
        $fields = array(
            'a.id',
            'a.scode',
            'a.subscode',
            'a.title',
            'a.subtitle',
            'a.date',
            'a.ico',
            'a.pics',
            'a.picstitle',
            'a.status',
            'a.visits',
            'a.likes',
            'a.oppose',
            'a.istop',
            'a.isrecommend',
            'a.isheadline',
            'a.sorting',
            'a.filename',
            'a.outlink',
            'a.author',
            'a.source',
            'a.tags',
            'a.keywords',
            'a.description',
            'a.enclosure',
            'a.create_user',
            'a.update_user',
            'a.create_time',
            'a.update_time',
            'b.name as sortname',
            'b.filename as sortfilename',
            'c.name as subsortname',
            'd.type',
            'd.name as modelname',
            'd.urlname'
        );
        $join = array(
            array(
                'ay_content_sort b',
                'a.scode=b.scode',
                'LEFT'
            ),
            array(
                'ay_content_sort c',
                'a.subscode=c.scode',
                'LEFT'
            ),
            array(
                'ay_model d',
                'b.mcode=d.mcode',
                'LEFT'
            )
        );

        // 先计算包含子栏目的编码集合（须在主查询构建前完成，避免共用实例状态）
        $scodes = array();
        if ($scode) {
            $this->scodes = array();
            $arr = explode(',', $scode);
            foreach ($arr as $value) {
                $scodes = $this->getSubScodes(trim($value));
            }
        }

        $model = parent::table('ay_content a')->field($fields)
            ->join($join)
            ->where("a.acode='" . escape_string($acode) . "'");
        if ($scodes) {
            $model = $model->in('a.scode', $scodes);
        }
        if ($keyword !== null && $keyword !== '') {
            $model = $model->like('a.title', $keyword);
        }
        if ($status === '0' || $status === '1') {
            $model = $model->where("a.status='" . $status . "'");
        }
        return $model->order($order)
            ->page(1, $num)
            ->select();
    }

    // 文章详情（全字段 + 扩展字段，显式指定区域）
    public function getDetail($id, $acode)
    {
        $field = array(
            'a.*',
            'b.name as sortname',
            'b.filename as sortfilename',
            'c.name as subsortname',
            'd.type',
            'd.name as modelname',
            'd.urlname',
            'e.*'
        );
        $join = array(
            array(
                'ay_content_sort b',
                'a.scode=b.scode',
                'LEFT'
            ),
            array(
                'ay_content_sort c',
                'a.subscode=c.scode',
                'LEFT'
            ),
            array(
                'ay_model d',
                'b.mcode=d.mcode',
                'LEFT'
            ),
            array(
                'ay_content_ext e',
                'a.id=e.contentid',
                'LEFT'
            )
        );
        return parent::table('ay_content a')->field($field)
            ->where("a.id='" . escape_string($id) . "'")
            ->where("a.acode='" . escape_string($acode) . "'")
            ->join($join)
            ->decode()
            ->find();
    }

    // ========== 写入方法（所有主表操作均强制 acode 过滤，不依赖 session） ==========

    // 添加文章
    public function addContent(array $data, $acode)
    {
        $data['acode'] = $acode;
        // 兜底默认值
        if (! isset($data['sorting'])) {
            $data['sorting'] = 255;
        }
        $data['visits'] = 0;
        $data['likes'] = 0;
        $data['oppose'] = 0;
        return parent::table('ay_content')->autoTime()->insertGetId($data);
    }

    // 修改文章（增量更新，强制区域过滤）
    public function modContent($id, array $data, $acode)
    {
        if (! $data) {
            return true;
        }
        return parent::table('ay_content')->autoTime()
            ->where("acode='" . escape_string($acode) . "'")
            ->where("id='" . escape_string($id) . "'")
            ->update($data);
    }

    // 删除文章（单个或逗号批量，强制区域过滤）
    public function delContent($ids, $acode)
    {
        return parent::table('ay_content')
            ->where("acode='" . escape_string($acode) . "'")
            ->delete($ids);
    }

    // 查询扩展内容是否存在
    public function findContentExt($contentId)
    {
        return parent::table('ay_content_ext')
            ->where("contentid='" . escape_string($contentId) . "'")
            ->find();
    }

    // 添加扩展内容
    public function addContentExt(array $data)
    {
        return parent::table('ay_content_ext')->insert($data);
    }

    // 修改扩展内容
    public function modContentExt($contentId, array $data)
    {
        return parent::table('ay_content_ext')
            ->where("contentid='" . escape_string($contentId) . "'")
            ->update($data);
    }

    // 删除扩展内容（单条或批量）
    public function delContentExt($ids)
    {
        return parent::table('ay_content_ext')->delete($ids, 'contentid');
    }

    // 查询引用指定文件路径的内容（ico/pics/content 字段）
    public function findContentRefs($path)
    {
        $like = escape_string($path);
        return parent::table('ay_content')->field('id,title')
            ->where("(ico LIKE '%" . $like . "%' OR pics LIKE '%" . $like . "%' OR content LIKE '%" . $like . "%')")
            ->select();
    }

    // 获取子栏目编码集
    private function getSubScodes($scode)
    {
        if (! $scode) {
            return $this->scodes;
        }
        $this->scodes[] = $scode;
        $subs = parent::table('ay_content_sort')->where("pcode='" . escape_string($scode) . "'")->column('scode');
        if ($subs) {
            foreach ($subs as $value) {
                $this->getSubScodes($value);
            }
        }
        return $this->scodes;
    }
}
