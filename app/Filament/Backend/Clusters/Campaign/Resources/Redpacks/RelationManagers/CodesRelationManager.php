<?php

namespace App\Filament\Backend\Clusters\Campaign\Resources\Redpacks\RelationManagers;

use App\Enums\Campaign\RedpackCodeStatus;
use App\Filament\Actions\Campaign\CreateCodeBulkAction;
use App\Filament\Tables\Columns\UserInfoColumn;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CodesRelationManager extends RelationManager
{
    protected static string $relationship = 'codes';

    protected static ?string $title = '红包码';

    protected static ?string $modelLabel = '红包码';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                // 金额仅在创建时确定，编辑不可改（防止套取资金）
                Forms\Components\Select::make('status')
                    ->label(__('backend.status'))
                    ->options([
                        RedpackCodeStatus::Active->value => RedpackCodeStatus::Active->getLabel(),
                        RedpackCodeStatus::Disabled->value => RedpackCodeStatus::Disabled->getLabel(),
                    ])
                    ->default(RedpackCodeStatus::Active->value)
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label('红包码')
                    ->searchable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('amount')
                    ->label('金额')
                    ->money('CNY'),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('backend.status'))
                    ->badge()
                    ->sortable(),
                UserInfoColumn::make(),
                Tables\Columns\TextColumn::make('claimed_ip')
                    ->label('领取IP')
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('claimed_at')
                    ->label('领取时间')
                    ->dateTime()
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('backend.created_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('backend.status'))
                    ->options(RedpackCodeStatus::class),
            ])
            ->headerActions([
                CreateCodeBulkAction::make(),
            ])
            ->recordActions([
                Actions\ActionGroup::make([
                    Actions\EditAction::make(),
                ]),
            ]);
    }

    public function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && $record->status === RedpackCodeStatus::Active;
    }

    public function canDelete(Model $record): bool
    {
        // 删除统一由 RedpackCodePolicy 禁止（资金凭证不物理删除）
        return false;
    }
}
