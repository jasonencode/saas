<?php

use App\Contracts\ServiceInterface;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

if (!function_exists('service')) {
    /**
     * 从服务容器中获取服务实例
     *
     * @template TClass of object
     *
     * @param  string|class-string<TClass>  $name
     * @param  array<string, mixed>  $parameters
     *
     * @throws InvalidArgumentException 服务未实现 ServiceInterface
     *
     * @return ($name is class-string<TClass> ? TClass : object)
     */
    function service(string $name, array $parameters = []): object
    {
        $instance = app($name, $parameters);

        // 检查服务是否实现了 ServiceInterface
        if (!$instance instanceof ServiceInterface) {
            $shortName = basename(str_replace('\\', '/', $name));

            throw new InvalidArgumentException(
                sprintf('Service [%s] must implement ServiceInterface.', basename($shortName))
            );
        }

        return $instance;
    }
}

/**
 * 用户权限判定
 *
 * @param  string  $ability  权限标识
 * @param  string|Model  $model  授权对象
 *
 * @return bool 是否有权限
 */
function userCan(string $ability, string|Model $model): bool
{
    $user = Auth::user();

    return $user instanceof Authorizable && $user->can($ability, $model);
}

/**
 * 判断当前面板是否是后台面板
 *
 * @return bool 是否后台面板
 */
function isBackend(): bool
{
    return filament()->getCurrentPanel()?->getId() === 'backend';
}

/**
 * 隐藏字符串中间的N位
 *
 * @param  string  $mobile  原始字符串
 * @param  int  $len  要隐藏的字符数
 * @param  string  $char  替换字符
 *
 * @throws InvalidArgumentException 字符串为空
 *
 * @return string 隐藏后的字符串
 */
function hideMobilePhoneNo(string $mobile, int $len = 4, string $char = '*'): string
{
    // 验证输入
    if (empty($mobile)) {
        throw new InvalidArgumentException('字符串不能为空');
    }

    $strLen = mb_strlen($mobile);

    // 如果隐藏长度大于等于字符串长度，取字符串长度的一半
    if ($len >= $strLen) {
        $len = (int) ceil($strLen / 2);
    }

    // 计算前后显示的长度
    $leftLength = (int) floor(($strLen - $len) / 2);
    $rightLength = (int) ceil(($strLen - $len) / 2);

    // 使用 mb_substr 处理多字节字符
    return mb_substr($mobile, 0, $leftLength).str_repeat($char, $len).mb_substr($mobile, -$rightLength);
}

/**
 * 生成敏感文件的访问 URL
 *
 * 默认读取私有磁盘（filesystems.private），磁盘支持临时签名链接（本地 serve / S3 / OSS）
 * 时返回短期签名 URL，过期后无法访问；不支持时返回 null，避免回退为永久 URL 导致敏感文件永久暴露。
 *
 * @param  string|null  $path  文件路径
 * @param  int  $minutes  签名链接有效期（分钟）
 * @param  string|null  $disk  磁盘名，默认取私有磁盘配置
 *
 * @return string|null 临时签名 URL，path 为空或磁盘不支持临时 URL 时返回 null
 */
function temporary_file_url(?string $path, int $minutes = 5, ?string $disk = null): ?string
{
    if (blank($path)) {
        return null;
    }

    $disk = Storage::disk($disk ?? config('filesystems.private'));

    if ($disk->providesTemporaryUrls()) {
        $url = $disk->temporaryUrl($path, now()->addMinutes($minutes));

        return is_string($url) && filled($url) ? $url : null;
    }

    // 磁盘不支持临时链接时不下发可永久访问的 URL，避免私有文件失去时限保护
    return null;
}

/**
 * 将扁平数组转换为树形结构
 *
 * @param  array  $list  原始数组
 * @param  string  $primaryKey  主键字段名
 * @param  string  $parentKey  父级字段名
 * @param  string  $childrenKey  子级字段名
 * @param  mixed  $parentValue  顶级父级值
 *
 * @throws InvalidArgumentException 数组项缺少必要字段
 *
 * @return array 树形结构数组
 */
function list2tree(
    array $list,
    string $primaryKey = 'id',
    string $parentKey = 'parent_id',
    string $childrenKey = 'children',
    mixed $parentValue = 0
): array {
    // 空数组快速返回
    if (empty($list)) {
        return [];
    }

    // 验证必要字段
    foreach ($list as $item) {
        if (!isset($item[$primaryKey], $item[$parentKey])) {
            throw new InvalidArgumentException(
                sprintf('数组项缺少必要字段：%s 或 %s', $primaryKey, $parentKey)
            );
        }
    }

    // 构建索引数组
    $refer = [];
    foreach ($list as $key => $item) {
        $refer[$item[$primaryKey]] = &$list[$key];
        // 初始化子节点数组
        $list[$key][$childrenKey] = [];
    }

    // 构建树形结构
    $tree = [];
    foreach ($list as $key => $item) {
        $parentId = $item[$parentKey];

        if ($parentId === $parentValue) {
            // 顶级节点
            $tree[] = &$list[$key];
        } elseif (isset($refer[$parentId])) {
            // 子级节点
            $refer[$parentId][$childrenKey][] = &$list[$key];
        }
    }

    // 移除空的子节点数组
    return array_map(static function ($item) use ($childrenKey) {
        if (empty($item[$childrenKey])) {
            unset($item[$childrenKey]);
        }

        return $item;
    }, $tree);
}

/**
 * 计算两个经纬度坐标之间的距离
 * 使用 Haversine 公式计算球面两点间的距离
 *
 * @param  float  $lat1  起点纬度
 * @param  float  $lng1  起点经度
 * @param  float  $lat2  终点纬度
 * @param  float  $lng2  终点经度
 * @param  float  $earthRadius  地球半径（千米）
 *                              6371.0    - 地球平均半径
 *                              6378.137  - WGS-84椭球体赤道半径
 *                              6356.752  - WGS-84椭球体极半径
 *
 * @throws InvalidArgumentException 经纬度超出范围
 *
 * @return float 距离（米）
 */
function calculateDistance(
    float $lat1,
    float $lng1,
    float $lat2,
    float $lng2,
    float $earthRadius = 6371.0
): float {
    // 验证经纬度范围
    if ($lat1 < -90 || $lat1 > 90 || $lat2 < -90 || $lat2 > 90) {
        throw new InvalidArgumentException('纬度必须在-90到90度之间');
    }
    if ($lng1 < -180 || $lng1 > 180 || $lng2 < -180 || $lng2 > 180) {
        throw new InvalidArgumentException('经度必须在-180到180度之间');
    }

    // 如果坐标相同，直接返回0
    if ($lat1 === $lat2 && $lng1 === $lng2) {
        return 0.0;
    }

    // 转换为弧度
    $radLat1 = deg2rad($lat1);
    $radLat2 = deg2rad($lat2);
    $latDiff = $radLat1 - $radLat2;
    $lngDiff = deg2rad($lng1 - $lng2);

    // Haversine 公式
    $sinLat = sin($latDiff / 2);
    $sinLng = sin($lngDiff / 2);
    $a = $sinLat * $sinLat + cos($radLat1) * cos($radLat2) * $sinLng * $sinLng;

    $distance = 2 * asin(sqrt($a));

    // 转换为米并保留两位小数
    return round($distance * $earthRadius * 1000, 2);
}
