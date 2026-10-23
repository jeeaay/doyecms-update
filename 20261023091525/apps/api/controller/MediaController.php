<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 * API 附件上传控制器：复用 upload() 内置存储/黑名单/图片压缩/打水印
 * 注：系统 upload.format 默认值（convention.php）已含 jpg/jpeg/png/gif/mp4/avi/flv/rar/zip/pdf 等；
 *     本控制器显式传入 API 专用白名单，补充 webp/mov/wmv，避免改动系统配置影响后台。
 */
namespace app\api\controller;

class MediaController extends ApiBaseController
{
    /**
     * API 上传白名单（显式传递给 upload() 第二参数）
     * 覆盖系统默认 + DESIGN.md 追加的 webp/mov/wmv
     */
    const ALLOWED_EXT = 'jpg,jpeg,png,gif,bmp,webp,xls,xlsx,doc,docx,ppt,pptx,rar,zip,pdf,txt,mp4,mov,avi,wmv,flv,rmvb,mp3,otf,ttf';

    public function upload()
    {
        // files 多文件优先，其次 file 单文件
        $inputName = null;
        if (isset($_FILES['files'])) {
            $inputName = 'files';
        } elseif (isset($_FILES['file'])) {
            $inputName = 'file';
        }

        if (! $inputName) {
            json(0, '未检测到上传文件！');
        }

        $files = $_FILES[$inputName];

        // PHP 整体上传错误（超限等）
        if (is_array($files['error'])) {
            foreach ($files['error'] as $e) {
                if ($e !== UPLOAD_ERR_OK && $e !== UPLOAD_ERR_NO_FILE) {
                    json(0, '上传失败：' . $this->phpUploadError($e));
                }
            }
        } else {
            if ($files['error'] !== UPLOAD_ERR_OK && $files['error'] !== UPLOAD_ERR_NO_FILE) {
                json(0, '上传失败：' . $this->phpUploadError($files['error']));
            }
            if ($files['error'] === UPLOAD_ERR_NO_FILE || $files['size'] === 0) {
                json(0, '未检测到上传文件！');
            }
        }

        $upload = upload($inputName, self::ALLOWED_EXT);
        if (! is_array($upload)) {
            json(0, $upload);
        }

        // enrich：type（image/video/file）/size/url
        $result = array();
        $baseUrl = get_http_url();
        $allName = is_array($files['name']) ? $files['name'] : array(
            $files['name']
        );
        $allSize = is_array($files['size']) ? $files['size'] : array(
            $files['size']
        );
        foreach ($upload as $idx => $path) {
            $ext = strtolower(pathinfo($allName[$idx], PATHINFO_EXTENSION));
            $result[] = array(
                'path' => $path,
                'url' => $baseUrl . $path,
                'type' => $this->guessType($ext),
                'size' => isset($allSize[$idx]) ? (int) $allSize[$idx] : 0
            );
        }
        json(1, $result);
    }

    private function guessType($ext)
    {
        $image = array(
            'jpg',
            'jpeg',
            'png',
            'gif',
            'bmp',
            'webp'
        );
        $video = array(
            'mp4',
            'mov',
            'avi',
            'wmv',
            'flv',
            'rmvb'
        );
        if (in_array($ext, $image))
            return 'image';
        if (in_array($ext, $video))
            return 'video';
        return 'file';
    }

    private function phpUploadError($code)
    {
        $map = array(
            UPLOAD_ERR_INI_SIZE => '超过 php.ini upload_max_filesize',
            UPLOAD_ERR_FORM_SIZE => '超过表单 MAX_FILE_SIZE',
            UPLOAD_ERR_PARTIAL => '文件上传不完整',
            UPLOAD_ERR_NO_TMP_DIR => '服务器临时目录不可用',
            UPLOAD_ERR_CANT_WRITE => '服务器写入失败',
            UPLOAD_ERR_EXTENSION => 'PHP 扩展阻止上传'
        );
        return isset($map[$code]) ? $map[$code] : ('未知错误 ' . $code);
    }
}
