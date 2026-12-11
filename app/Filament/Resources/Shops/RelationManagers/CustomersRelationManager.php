<?php

namespace App\Filament\Resources\Shops\RelationManagers;

use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CustomersRelationManager extends RelationManager
{
    protected static string $relationship = 'customers';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return app()->getLocale() === 'ar' ? 'عملاء المتجر' : 'Shop Clients';
    }

    public function form(Schema $schema): Schema
    {
        $isAr = app()->getLocale() === 'ar';

        return $schema->components([
            TextInput::make('name')
                ->label($isAr ? 'الاسم' : 'Name')
                ->required(),
            TextInput::make('phone')
                ->label($isAr ? 'رقم الجوال' : 'Phone')
                ->tel()
                ->required(),
            TextInput::make('email')
                ->label($isAr ? 'البريد الإلكتروني' : 'Email')
                ->email(),
            DatePicker::make('birthday')
                ->label($isAr ? 'تاريخ الميلاد' : 'Birthday'),
            Select::make('gender')
                ->label($isAr ? 'الجنس' : 'Gender')
                ->options([
                    'male' => __('Male'),
                    'female' => __('Female'),
                    'other' => __('Other'),
                ]),
            Select::make('language')
                ->label($isAr ? 'اللغة' : 'Language')
                ->options([
                    'ar' => __('Arabic'),
                    'en' => __('English'),
                ])
                ->default('ar')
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
                    ->label($isAr ? 'الاسم' : 'Name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label($isAr ? 'الجوال' : 'Phone')
                    ->searchable(),
                TextColumn::make('email')
                    ->label($isAr ? 'البريد' : 'Email')
                    ->searchable(),
                TextColumn::make('birthday')
                    ->label($isAr ? 'الميلاد' : 'Birthday')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('status')
                    ->label($isAr ? 'الحالة' : 'Status')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
                TextColumn::make('created_at')
                    ->label($isAr ? 'تاريخ التسجيل' : 'Joined')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
