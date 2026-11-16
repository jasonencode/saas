<?php

namespace App\Filament\Forms\Foundation;

use App\Filament\Forms\Components\TenantSelect;
use Filament\Forms;
use Filament\Schemas\Schema;

class AlipayForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TenantSelect::make()
                    ->columnSpanFull(),
                Forms\Components\TextInput::make('name')
                    ->label('配置名称')
                    ->required(),
                Forms\Components\Toggle::make('status')
                    ->label(__('backend.status'))
                    ->inline(false)
                    ->inlineLabel(false)
                    ->default(true),
                Forms\Components\TextInput::make('app_id')
                    ->label('AppId')
                    ->required(),
                Forms\Components\Textarea::make('private_key')
                    ->label('应用私钥')
                    ->rows(8)
                    ->formatStateUsing(static fn (): null => null)
                    ->dehydrated(static fn (?string $state): bool => filled($state))
                    ->nullable()
                    ->helperText('从支付宝密钥工具导出，PKCS#8 或 PKCS#1 均兼容；编辑时留空保留原私钥'),
                Forms\Components\Textarea::make('app_public_cert')
                    ->label('应用公钥证书')
                    ->rows(8)
                    ->helperText('PEM 内容（应用公钥证书 appCertPublicKey_*.crt）'),
                Forms\Components\Textarea::make('alipay_public_cert')
                    ->label('支付宝公钥证书')
                    ->rows(8)
                    ->helperText('PEM 内容（支付宝公钥证书 alipayCertPublicKey_RSA2.crt）'),
                Forms\Components\Textarea::make('alipay_root_cert')
                    ->label('支付宝根证书')
                    ->rows(8)
                    ->helperText('PEM 内容（支付宝根证书 alipayRootCert.crt）'),
            ]);
    }
}
