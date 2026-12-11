<?php

namespace App\Filament\Resources\Shops\RelationManagers;

use App\Support\NotificationTemplates;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class BranchesRelationManager extends RelationManager
{
    protected static string $relationship = 'branches';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return app()->getLocale() === 'ar' ? 'الفروع والمواقع (GPS)' : 'Branches & Locations (GPS)';
    }

    public function form(Schema $schema): Schema
    {
        $isAr = app()->getLocale() === 'ar';

        return $schema->components([
            TextInput::make('name')
                ->label($isAr ? 'اسم الفرع' : 'Branch Name')
                ->required(),
            TextInput::make('phone')
                ->label($isAr ? 'هاتف الفرع' : 'Phone')
                ->tel(),
            TextInput::make('address')
                ->label($isAr ? 'العنوان' : 'Address')
                ->columnSpanFull(),
            TextInput::make('latitude')
                ->label($isAr ? 'خط العرض (Latitude)' : 'Latitude')
                ->numeric()
                ->placeholder('e.g. 24.7136'),
            TextInput::make('longitude')
                ->label($isAr ? 'خط الطول (Longitude)' : 'Longitude')
                ->numeric()
                ->placeholder('e.g. 46.6753'),
            Select::make('nearby_template')
                ->label($isAr ? 'قالب رسالة القرب الجاهز' : 'Nearby Message Template')
                ->placeholder($isAr ? 'اختر قالباً جاهزاً أو اكتب رسالة مخصصة أدناه...' : 'Choose a ready template or write custom below...')
                ->options(fn () => NotificationTemplates::nearbySelectOptions($this->getOwnerRecord()->name))
                ->dehydrated(false)
                ->live()
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    if (! filled($state)) {
                        return;
                    }
                    $templates = NotificationTemplates::nearby($this->getOwnerRecord()->name);
                    if (isset($templates[$state])) {
                        $set('nearby_message', $templates[$state]['message']);
                    }
                })
                ->columnSpanFull(),
            TextInput::make('nearby_message')
                ->label($isAr ? 'رسالة إشعار القرب (شاشة القفل)' : 'Nearby Lock-Screen Message')
                ->maxLength(120)
                ->columnSpanFull(),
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
                    ->label($isAr ? 'الفرع' : 'Branch')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('address')
                    ->label($isAr ? 'العنوان' : 'Address')
                    ->searchable()
                    ->limit(35),
                TextColumn::make('phone')
                    ->label($isAr ? 'الهاتف' : 'Phone'),
                TextColumn::make('gps')
                    ->label('GPS')
                    ->state(fn ($record): string => ($record->latitude !== null && $record->longitude !== null)
                        ? "{$record->latitude}, {$record->longitude}"
                        : ($isAr ? 'غير محدد' : 'Not set'))
                    ->badge()
                    ->color(fn ($record): string => ($record->latitude !== null && $record->longitude !== null) ? 'success' : 'gray'),
                TextColumn::make('nearby_message')
                    ->label($isAr ? 'رسالة القرب' : 'Nearby Message')
                    ->limit(35),
                TextColumn::make('status')
                    ->label($isAr ? 'الحالة' : 'Status')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                Action::make('maps')
                    ->label($isAr ? 'الخريطة' : 'Map')
                    ->icon('heroicon-o-map-pin')
                    ->color('info')
                    ->visible(fn ($record): bool => $record->latitude !== null && $record->longitude !== null)
                    ->url(fn ($record): string => "https://www.google.com/maps?q={$record->latitude},{$record->longitude}")
                    ->openUrlInNewTab(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }
}
