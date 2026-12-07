<?php

namespace App\Filament\Resources\Customers;

use App\Models\Customer;
use App\Models\Shop;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 12;

    public static function getNavigationGroup(): ?string
    {
        return __('Loyalty Operations');
    }

    public static function getNavigationLabel(): string
    {
        return __('Customers');
    }

    public static function getModelLabel(): string
    {
        return __('Customer');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Customers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('phone')->tel()->required(),
            TextInput::make('email')->email(),
            DatePicker::make('birthday'),
            Select::make('gender')->options([
                'male' => __('Male'),
                'female' => __('Female'),
                'other' => __('Other'),
            ]),
            Select::make('language')->options([
                'ar' => __('Arabic'),
                'en' => __('English'),
            ])->default('ar')->required(),
            Select::make('status')->options([
                'active' => __('Active'),
                'inactive' => __('Inactive'),
            ])->default('active')->required(),
            Placeholder::make('registered_shops')
                ->label(fn () => app()->getLocale() === 'ar' ? 'المتاجر المسجّل بها' : 'Registered Shops')
                ->content(function (?Customer $record): string {
                    if (! $record) {
                        return '—';
                    }

                    $shopNames = $record->shops()->pluck('shops.name')->all();

                    if ($shopNames === []) {
                        return app()->getLocale() === 'ar' ? 'غير مرتبط بمتجر' : 'No shop linked';
                    }

                    return implode('، ', $shopNames);
                })
                ->visibleOn('edit')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('shops'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('phone')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('shops.name')
                    ->label(fn () => app()->getLocale() === 'ar' ? 'المتاجر المسجّل بها' : 'Registered Shops')
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->placeholder(fn () => app()->getLocale() === 'ar' ? 'غير مرتبط بمتجر' : 'No shop linked'),
                TextColumn::make('loyalty_cards_count')->counts('loyaltyCards')->label('Cards'),
                TextColumn::make('language')->badge(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('shop_id')
                    ->label(fn () => app()->getLocale() === 'ar' ? 'المتجر' : 'Shop')
                    ->options(fn () => Shop::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->preload()
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->forShop((int) $data['value'])
                        : $query),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => \App\Filament\Resources\Customers\Pages\ListCustomers::route('/'),
            'create' => \App\Filament\Resources\Customers\Pages\CreateCustomer::route('/create'),
            'edit' => \App\Filament\Resources\Customers\Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
