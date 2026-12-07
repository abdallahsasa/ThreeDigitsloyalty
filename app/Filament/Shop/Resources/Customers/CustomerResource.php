<?php

namespace App\Filament\Shop\Resources\Customers;

use App\Filament\Shop\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Shop\Resources\Customers\Pages\EditCustomer;
use App\Filament\Shop\Resources\Customers\Pages\ListCustomers;
use App\Filament\Shop\Resources\Customers\Schemas\CustomerForm;
use App\Filament\Shop\Resources\Customers\Tables\CustomersTable;
use App\Models\Customer;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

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

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $shopId = Filament::getTenant()?->id ?? auth()->user()?->shop_id;

        if (! $shopId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->forShop((int) $shopId);
    }


    public static function form(Schema $schema): Schema
    {
        return CustomerForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CustomersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}
