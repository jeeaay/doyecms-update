<?php
/**
 * ZIP 压缩包安全解压工具。
 *
 * 优先使用 PHP zip 扩展（ZipArchive）；服务器未安装 zip 扩展时，
 * 自动回退到纯 PHP 解析 ZIP 中央目录并使用 zlib 解压 Deflate 条目，
 * 从而避免更新机制强依赖 php_zip 扩展。
 */
namespace core\basic;

class ZipExtractor
{
    /**
     * 解压 ZIP 到目标目录。
     *
     * @param string $zipFile ZIP 文件路径
     * @param string $destDir 解压目标目录
     * @param bool $forcePurePhp 强制使用纯 PHP 解析（用于兼容性测试）
     * @return bool
     * @throws \Exception
     */
    public static function extract($zipFile, $destDir, $forcePurePhp = false)
    {
        if (! is_file($zipFile)) {
            throw new \Exception('压缩包文件不存在：' . $zipFile);
        }
        if (! is_dir($destDir) && ! @mkdir($destDir, 0755, true) && ! is_dir($destDir)) {
            throw new \Exception('无法创建解压目录：' . $destDir);
        }
        $realDest = realpath($destDir);
        if ($realDest === false) {
            throw new \Exception('解压目录不可用：' . $destDir);
        }
        $realDest = str_replace('\\', '/', $realDest);

        if (! $forcePurePhp && class_exists('ZipArchive')) {
            return self::extractWithZipArchive($zipFile, $realDest);
        }
        return self::extractPurePhp($zipFile, $realDest);
    }

    /**
     * 使用 ZipArchive 解压。
     *
     * @param string $zipFile ZIP 文件
     * @param string $realDest 目标目录
     * @return bool
     * @throws \Exception
     */
    private static function extractWithZipArchive($zipFile, $realDest)
    {
        $zip = new \ZipArchive();
        $opened = $zip->open($zipFile);
        if ($opened !== true) {
            throw new \Exception('无法打开压缩包（ZipArchive 错误码 ' . $opened . '）');
        }
        try {
            $total = $zip->numFiles;
            for ($i = 0; $i < $total; $i ++) {
                $name = $zip->getNameIndex($i);
                if ($name === false) {
                    continue;
                }
                $isDir = substr($name, -1) === '/' || substr($name, -1) === '\\';
                $relative = self::normalizeEntryPath($name);
                if ($relative === '') {
                    continue;
                }
                $target = $realDest . '/' . $relative;
                if ($isDir) {
                    if (! is_dir($target) && ! @mkdir($target, 0755, true) && ! is_dir($target)) {
                        throw new \Exception('无法创建压缩包目录：' . $relative);
                    }
                    continue;
                }
                $content = $zip->getFromIndex($i);
                if ($content === false) {
                    throw new \Exception('读取压缩包文件失败：' . $name);
                }
                self::writeExtractedFile($target, $content, $relative);
            }
        } finally {
            $zip->close();
        }
        return true;
    }

    /**
     * 纯 PHP 解析 ZIP（兜底方案，不依赖 php_zip 扩展）。
     *
     * @param string $zipFile ZIP 文件
     * @param string $realDest 目标目录
     * @return bool
     * @throws \Exception
     */
    private static function extractPurePhp($zipFile, $realDest)
    {
        $fp = @fopen($zipFile, 'rb');
        if (! $fp) {
            throw new \Exception('无法读取压缩包');
        }
        try {
            $stat = fstat($fp);
            $fileSize = isset($stat['size']) ? (int) $stat['size'] : 0;
            if ($fileSize < 22) {
                throw new \Exception('压缩包格式无效');
            }

            // 定位 End of Central Directory（EOCD）
            $tailLen = min($fileSize, 65557);
            fseek($fp, $fileSize - $tailLen);
            $tail = fread($fp, $tailLen);
            $eocdPos = strrpos($tail, "PK\x05\x06");
            if ($eocdPos === false) {
                throw new \Exception('压缩包缺少 ZIP 目录信息');
            }
            $eocdData = substr($tail, $eocdPos + 4, 18);
            if (strlen($eocdData) < 18) {
                throw new \Exception('压缩包 ZIP 目录信息不完整');
            }
            $eocd = unpack('vdisk/vcdDisk/ventriesDisk/ventries', substr($eocdData, 0, 8));
            $sizes = unpack('VcdSize/VcdOffset', substr($eocdData, 8, 8));
            $entries = (int) $eocd['entries'];
            $cdSize = (int) $sizes['cdSize'];
            $cdOffset = (int) $sizes['cdOffset'];
            if ($entries === 0) {
                return true;
            }
            if ($entries === 0xFFFF || $cdSize === 0xFFFFFFFF || $cdOffset === 0xFFFFFFFF) {
                throw new \Exception('暂不支持 ZIP64 压缩包格式');
            }
            if ($cdOffset < 0 || $cdOffset + $cdSize > $fileSize) {
                throw new \Exception('压缩包目录偏移无效');
            }

            fseek($fp, $cdOffset);
            $centralDir = fread($fp, $cdSize);
            if ($centralDir === false || strlen($centralDir) < $cdSize) {
                throw new \Exception('读取压缩包目录失败');
            }

            $offset = 0;
            for ($i = 0; $i < $entries; $i ++) {
                if (substr($centralDir, $offset, 4) !== "PK\x01\x02") {
                    throw new \Exception('压缩包中央目录条目损坏');
                }
                $header = unpack(
                    'vversionMade/vversionNeeded/vflags/vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdiskStart/vinternalAttr/VexternalAttr/VlocalOffset',
                    substr($centralDir, $offset + 4, 42)
                );
                if (! is_array($header)) {
                    throw new \Exception('压缩包中央目录条目读取失败');
                }
                $nameLen = (int) $header['nameLen'];
                $extraLen = (int) $header['extraLen'];
                $commentLen = (int) $header['commentLen'];
                $name = substr($centralDir, $offset + 46, $nameLen);
                $offset += 46 + $nameLen + $extraLen + $commentLen;

                $isDir = substr($name, -1) === '/' || substr($name, -1) === '\\';
                $relative = self::normalizeEntryPath($name);
                if ($relative === '') {
                    continue;
                }
                $target = $realDest . '/' . $relative;
                if ($isDir) {
                    if (! is_dir($target) && ! @mkdir($target, 0755, true) && ! is_dir($target)) {
                        throw new \Exception('无法创建压缩包目录：' . $relative);
                    }
                    continue;
                }

                $localOffset = (int) $header['localOffset'];
                if ($localOffset < 0 || $localOffset + 30 > $fileSize) {
                    throw new \Exception('压缩包文件偏移无效：' . $name);
                }
                fseek($fp, $localOffset);
                $localHeader = fread($fp, 30);
                if (strlen($localHeader) < 30 || substr($localHeader, 0, 4) !== "PK\x03\x04") {
                    throw new \Exception('压缩包本地文件头损坏：' . $name);
                }
                $local = unpack('vversion/vflags/vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen', substr($localHeader, 4, 26));
                $dataOffset = $localOffset + 30 + (int) $local['nameLen'] + (int) $local['extraLen'];
                $compSize = (int) $header['compSize'];
                if ($dataOffset + $compSize > $fileSize) {
                    throw new \Exception('压缩包条目数据越界：' . $name);
                }
                fseek($fp, $dataOffset);
                $compressed = $compSize > 0 ? fread($fp, $compSize) : '';
                if ($compSize > 0 && strlen($compressed) !== $compSize) {
                    throw new \Exception('读取压缩包条目失败：' . $name);
                }

                $method = (int) $header['method'];
                if ($method === 0) {
                    $content = $compressed;
                } elseif ($method === 8) {
                    if (! function_exists('gzinflate')) {
                        throw new \Exception('服务器未启用 zlib 扩展，无法解压压缩包');
                    }
                    $content = @gzinflate($compressed);
                    if ($content === false) {
                        throw new \Exception('解压压缩包条目失败：' . $name);
                    }
                } else {
                    throw new \Exception('压缩包使用了不支持的压缩方式（method=' . $method . '）');
                }

                if (isset($header['crc']) && (string) sprintf('%u', crc32($content)) !== (string) sprintf('%u', $header['crc'])) {
                    throw new \Exception('压缩包文件校验失败：' . $name);
                }
                self::writeExtractedFile($target, $content, $relative);
            }
        } finally {
            fclose($fp);
        }
        return true;
    }

    /**
     * 规范化并校验压缩包内路径。
     *
     * @param string $name 原始条目路径
     * @return string
     * @throws \Exception
     */
    private static function normalizeEntryPath($name)
    {
        $name = str_replace('\\', '/', (string) $name);
        $name = ltrim($name, '/');
        if ($name === '') {
            return '';
        }
        if (preg_match('/^[a-zA-Z]:/', $name)) {
            throw new \Exception('压缩包包含非法绝对路径：' . $name);
        }
        $parts = explode('/', $name);
        $clean = array();
        foreach ($parts as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                throw new \Exception('压缩包包含非法路径：' . $name);
            }
            $clean[] = $part;
        }
        return implode('/', $clean);
    }

    /**
     * 写入解压文件。
     *
     * @param string $target 目标文件
     * @param string $content 内容
     * @param string $relative 相对路径
     * @return void
     * @throws \Exception
     */
    private static function writeExtractedFile($target, $content, $relative)
    {
        $dir = dirname($target);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \Exception('无法创建目录：' . dirname($relative));
        }
        if (file_put_contents($target, $content) === false) {
            throw new \Exception('写入解压文件失败：' . $relative);
        }
    }
}
