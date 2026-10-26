<?php
namespace app\home\controller;

use core\basic\Controller;

class SpecController extends Controller
{
    public function index()
    {
        // 专题页均为后台生成的静态HTML，nginx命中静态文件时不会进入本控制器；
        // 能走到这里说明请求的专题静态文件不存在，统一返回404
        _404('404 Not Found');
    }
}
