<?php

namespace App\Filament\Resources\Shops\RelationManagers;

use Filament\Actions\Action;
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
use Illuminate\Support\Str;

class LoyaltyCardsRelationManager extends RelationManager
{
    protected static string $relationship = 'loyaltyCards';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return app()->getLocale() === 'ar' ? 'بطاقات الولاء' : 'Loyalty Cards';
    }

    public function form(Schema $schema): Schema
    {
        $isAr = app()->getLocale() === 'ar';

        return $schema->components([
            Select::make('customer_id')
                ->label($isAr ? 'العميل' : 'Customer')
                ->relationship('customer', 'name')
                ->searchable(['name', 'phone'])
                ->preload()
                ->required(),
            Select::make('campaign_id')
                ->label($isAr ? 'الحملة' : 'Campaign')
                ->relationship(
                    name: 'campaign',
                    titleAttribute: 'name',
                    modifyQueryUsing: fn (Builder $query) => $query
                        ->withoutGlobalScopes()
                        ->where('shop_id', $this->getOwnerRecord()->id)
                )
                ->preload()
                ->required(),
            TextInput::make('token')
                ->default(fn () => Str::random(32))
                ->required()
                ->maxLength(64)
                ->unique(ignoreRecord: true)
                ->readOnly(fn (string $operation): bool => $operation === 'edit'),
            TextInput::make('current_stamps_count')
                ->label($isAr ? 'عدد الأختام' : 'Current Stamps')
                ->numeric()
                ->minValue(0)
                ->default(0)
                ->required(),
            Select::make('reward_status')
                ->label($isAr ? 'حالة المكافأة' : 'Reward Status')
                ->options([
                    'not_ready' => __('Not Ready'),
                    'ready' => __('Ready'),
                    'redeemed' => __('Redeemed'),
                    'expired' => __('Expired'),
                ])
                ->default('not_ready')
                ->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        $isAr = app()->getLocale() === 'ar';

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'campaign']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('customer.name')
                    ->label($isAr ? 'العميل' : 'Customer')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('customer.phone')
                    ->label($isAr ? 'الجوال' : 'Phone')
                    ->searchable(),
                TextColumn::make('campaign.name')
                    ->label($isAr ? 'الحملة' : 'Campaign'),
                TextColumn::make('current_stamps_count')
                    ->label($isAr ? 'الأختام' : 'Stamps')
                    ->formatStateUsing(fn ($record): string => "{$record->current_stamps_count} / " . max(1, (int) ($record->campaign?->required_purchases_count ?? 8)))
                    ->badge()
                    ->color('primary')
                    ->sortable(),
                TextColumn::make('reward_status')
                    ->label($isAr ? 'الحالة' : 'Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'ready' => 'success',
                        'redeemed' => 'info',
                        'expired' => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('last_activity_date')
                    ->label($isAr ? 'آخر نشاط' : 'Last Activity')
                    ->dateTime()
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                Action::make('open_card')
                    ->label($isAr ? 'عرض البطاقة' : 'View Card')
                    ->icon('heroicon-o-identification')
                    ->color('info')
                    ->url(fn ($record): string => route('loyalty-card.show', $record->token))
                    ->openUrlInNewTab(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }
}
