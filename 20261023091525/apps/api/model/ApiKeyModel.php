<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 * @author XingMeng
 * @email hnxsh@foxmail.com
 *   API密钥模型类
 */
namespace app\api\model;

use core\basic\Model;

class ApiKeyModel extends Model
{

    // 根据accessKey获取密钥信息
    public function getByKey($accessKey)
    {
        return parent::table('ay_api_key')->where("access_key='" . escape_string($accessKey) . "'")->find();
    }

    // 累加调用次数并记录最近调用时间
    public function incrCall($id)
    {
        parent::table('ay_api_key')->where("id='" . escape_string($id) . "'")->setInc('call_count', 1);
        return parent::table('ay_api_key')->where("id='" . escape_string($id) . "'")->setField('last_time', get_datetime());
    }

    // 写调用日志
    public function addLog($data)
    {
        return parent::table('ay_api_log')->insert($data);
    }

    // 获取绑定的后台用户（用于校验用户是否存在且启用）
    public function getUser($userId)
    {
        return parent::table('ay_user')->field('id,ucode,username,realname,status')->where("id='" . escape_string($userId) . "'")->find();
    }
}
