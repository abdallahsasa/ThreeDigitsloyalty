<?php

namespace App\Filament\Resources\Shops;

use App\Filament\Resources\Shops\Pages\CreateShop;
use App\Filament\Resources\Shops\Pages\EditShop;
use App\Filament\Resources\Shops\Pages\ListShops;
use App\Filament\Resources\Shops\RelationManagers\BranchesRelationManager;
use App\Filament\Resources\Shops\RelationManagers\CustomersRelationManager;
use App\Filament\Resources\Shops\RelationManagers\LoyaltyCampaignsRelationManager;
use App\Filament\Resources\Shops\RelationManagers\LoyaltyCardsRelationManager;
use App\Filament\Resources\Shops\RelationManagers\UsersRelationManager;
use App\Filament\Resources\Shops\Schemas\ShopForm;
use App\Filament\Resources\Shops\Tables\ShopsTable;
use App\Models\Shop;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ShopResource extends Resource
{
    protected static ?string $model = Shop::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    public static function getNavigationLabel(): string
    {
        return __('Shops');
    }

    public static function getModelLabel(): string
    {
        return __('Shop');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Shops');
    }


    public static function form(Schema $schema): Schema
    {
        return ShopForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ShopsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            BranchesRelationManager::class,
            CustomersRelationManager::class,
            LoyaltyCardsRelationManager::class,
            LoyaltyCampaignsRelationManager::class,
            UsersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShops::route('/'),
            'create' => CreateShop::route('/create'),
            'edit' => EditShop::route('/{record}/edit'),
        ];
    }
}
