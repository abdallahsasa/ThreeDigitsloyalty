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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return app()->getLocale() === 'ar' ? 'الملاك والموظفون' : 'Owners & Staff';
    }

    public function form(Schema $schema): Schema
    {
        $isAr = app()->getLocale() === 'ar';

        return $schema->components([
            TextInput::make('name')
                ->label($isAr ? 'الاسم' : 'Name')
                ->required(),
            TextInput::make('email')
                ->label($isAr ? 'البريد الإلكتروني' : 'Email')
                ->email()
                ->unique(ignoreRecord: true)
                ->required(),
            TextInput::make('password')
                ->label($isAr ? 'كلمة المرور' : 'Password')
                ->password()
                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->required(fn (string $operation): bool => $operation === 'create'),
            Select::make('branch_id')
                ->label($isAr ? 'الفرع' : 'Branch')
                ->relationship(
                    name: 'branch',
                    titleAttribute: 'name',
                    modifyQueryUsing: fn (Builder $query) => $query
                        ->withoutGlobalScopes()
                        ->where('shop_id', $this->getOwnerRecord()->id)
                )
                ->preload(),
            Select::make('roles')
                ->label($isAr ? 'الصلاحية' : 'Roles')
                ->relationship('roles', 'name')
                ->multiple()
                ->preload(),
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
                TextColumn::make('email')
                    ->label($isAr ? 'البريد الإلكتروني' : 'Email')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label($isAr ? 'الصلاحيات' : 'Roles')
                    ->badge()
                    ->color('primary'),
                TextColumn::make('branch.name')
                    ->label($isAr ? 'الفرع' : 'Branch')
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label($isAr ? 'تاريخ الإضافة' : 'Created')
                    ->dateTime()
                    ->sortable(),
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
