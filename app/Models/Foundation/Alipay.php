<?php

namespace App\Models\Foundation;

use App\Models\Model;
use App\Models\Traits\BelongsToTenant;
use App\Models\Traits\HasEasyStatus;
use App\Policies\Foundation\AlipayPolicy;
use GeneaLabs\LaravelModelCaching\Traits\Cachable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\SoftDeletes;
use Yansongda\Pay\Pay;

#[Hidden(['private_key'])]
#[Unguarded]
#[UsePolicy(AlipayPolicy::class)]
class Alipay extends Model
{
    use BelongsToTenant,
        Cachable,
        HasEasyStatus,
        SoftDeletes;

    /**
     * 临时证书文件路径（用于清理）
     *
     * @var string[]
     */
    public array $tempCertFiles = [];

    protected function casts(): array
    {
        return [
            'private_key' => 'encrypted',
        ];
    }

    /**
     * 证书是否齐全（yansongda v3 仅支持证书模式）
     */
    public function isConfigured(): bool
    {
        return filled($this->app_id)
            && filled($this->private_key)
            && filled($this->app_public_cert)
            && filled($this->alipay_public_cert)
            && filled($this->alipay_root_cert);
    }

    /**
     * 构建 yansongda/pay 配置数组
     *
     * 支付宝 SDK 证书模式要求证书文件路径；库表存 PEM 内容，这里写入临时文件。
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        $appPublicCert = $this->resolveCertPath($this->app_public_cert);
        $alipayPublicCert = $this->resolveCertPath($this->alipay_public_cert);
        $alipayRootCert = $this->resolveCertPath($this->alipay_root_cert);

        return [
            '_force' => true,
            'alipay' => [
                'default' => [
                    'app_id' => $this->app_id,
                    'app_secret_cert' => $this->private_key,
                    'app_public_cert_path' => $appPublicCert,
                    'alipay_public_cert_path' => $alipayPublicCert,
                    'alipay_root_cert_path' => $alipayRootCert,
                    'mode' => Pay::MODE_NORMAL,
                ],
            ],
        ];
    }

    /**
     * 若为 PEM 内容则写入临时文件，否则原样返回路径
     */
    private function resolveCertPath(?string $cert): ?string
    {
        if (empty($cert)) {
            return null;
        }

        if (is_file($cert)) {
            return $cert;
        }

        $path = tempnam(sys_get_temp_dir(), 'alipay_cert_');
        file_put_contents($path, $cert);

        $this->tempCertFiles[] = $path;

        return $path;
    }

    /**
     * 清理临时证书文件
     */
    public function cleanupTempFiles(): void
    {
        foreach ($this->tempCertFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        $this->tempCertFiles = [];
    }
}
