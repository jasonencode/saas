<?php

namespace App\Console\Commands\User;

use App\Rules\IdCardRule;
use App\Support\AES\AES;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

#[Signature('realname:upgrade-encryption {--write : 将旧 CBC 密文转换为 GCM} {--trusted-source : 确认存量数据来源可信且已备份}')]
#[Description('检查并转换可信存量实名密文，默认仅检查')]
class UpgradeRealnameEncryption extends Command
{
    public function handle(): int
    {
        if ($this->option('write') && !$this->option('trusted-source')) {
            $this->error('写入前必须确认存量数据来源可信且已备份，并显式传入 --trusted-source。');

            return self::FAILURE;
        }

        $count = 0;

        try {
            DB::transaction(function () use (&$count): void {
                DB::table('user_realnames')
                    ->whereNotNull('id_card_number')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->chunkById(100, function (Collection $records) use (&$count): void {
                        foreach ($records as $record) {
                            $payload = $record->id_card_number;

                            if (count(explode('|', $payload)) === 3) {
                                continue;
                            }

                            $plaintext = $this->decryptLegacy($payload);
                            $count++;

                            if ($this->option('write')) {
                                $updated = DB::table('user_realnames')
                                    ->where('id', $record->id)
                                    ->where('id_card_number', $payload)
                                    ->update(['id_card_number' => AES::encrypt($plaintext)]);

                                if ($updated !== 1) {
                                    throw new RuntimeException('存量密文已发生变化');
                                }
                            }
                        }
                    });
            });
        } catch (Throwable) {
            $this->error('转换失败，写入已全部回滚。请检查密钥、数据格式及可信来源；命令不输出实名内容。');

            return self::FAILURE;
        }

        $this->info(sprintf('%s %d 条旧密文。', $this->option('write') ? '已转换' : '已检查（未写入）', $count));

        return self::SUCCESS;
    }

    /**
     * 仅供显式存量升级使用，常规读取仍只接受认证 GCM 密文
     *
     * @throws RuntimeException 数据格式、密钥或身份证校验失败
     */
    private function decryptLegacy(string $payload): string
    {
        $parts = explode('|', $payload);
        $key = config('custom.aes_key');

        if (count($parts) !== 2 || !is_string($key) || $key === '') {
            throw new RuntimeException('旧密文格式或密钥错误');
        }

        $iv = base64_decode($parts[0], true);
        $ciphertext = base64_decode($parts[1], true);

        if ($iv === false || strlen($iv) !== 16 || $ciphertext === false || $ciphertext === '') {
            throw new RuntimeException('旧密文格式错误');
        }

        $plaintext = openssl_decrypt($ciphertext, 'aes-256-cbc', hash('sha256', $key, true), OPENSSL_RAW_DATA, $iv);

        if ($plaintext === false || Validator::make(['id_card_number' => $plaintext], ['id_card_number' => ['required', new IdCardRule]])->fails()) {
            throw new RuntimeException('旧密文内容校验失败');
        }

        return $plaintext;
    }
}
