<?php

namespace App\Filament\Resources\Shops\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class LoyaltyCampaignsRelationManager extends RelationManager
{
    protected static string $relationship = 'loyaltyCampaigns';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return app()->getLocale() === 'ar' ? 'حملات الولاء' : 'Loyalty Campaigns';
    }

    public function form(Schema $schema): Schema
    {
        $isAr = app()->getLocale() === 'ar';

        return $schema->components([
            TextInput::make('name')
                ->label($isAr ? 'اسم الحملة' : 'Campaign Name')
                ->required(),
            Select::make('type')
                ->label($isAr ? 'النوع' : 'Type')
                ->options([
                    'stamps' => $isAr ? 'أختام' : 'Stamps',
                    'points' => $isAr ? 'نقاط' : 'Points',
                ])
                ->default('stamps')
                ->required(),
            TextInput::make('required_purchases_count')
                ->label($isAr ? 'عدد الأختام المطلوبة' : 'Required Stamps')
                ->numeric()
                ->minValue(1)
                ->default(8)
                ->required(),
            TextInput::make('reward_name')
                ->label($isAr ? 'اسم المكافأة' : 'Reward Name')
                ->required(),
            Select::make('status')
                ->label($isAr ? 'الحالة' : 'Status')
                ->options([
                    'active' => __('Active'),
                    'inactive' => __('Inactive'),
                ])
                ->default('active')
                ->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        $isAr = app()->getLocale() === 'ar';

        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label($isAr ? 'الحملة' : 'Campaign')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('required_purchases_count')
                    ->label($isAr ? 'الأختام المطلوبة' : 'Required Stamps')
                    ->badge()
                    ->color('primary'),
                TextColumn::make('reward_name')
                    ->label($isAr ? 'المكافأة' : 'Reward')
                    ->searchable(),
                TextColumn::make('status')
                    ->label($isAr ? 'الحالة' : 'Status')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }
}
