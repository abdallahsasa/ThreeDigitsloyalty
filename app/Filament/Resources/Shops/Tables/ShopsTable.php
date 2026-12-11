<?php

namespace App\Filament\Resources\Shops\Tables;

use App\Models\Shop;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ShopsTable
{
    public static function configure(Table $table): Table
    {
        $isAr = app()->getLocale() === 'ar';

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                ImageColumn::make('logo')
                    ->label($isAr ? 'الشعار' : 'Logo')
                    ->disk('uploads')
                    ->circular()
                    ->defaultImageUrl(asset('images/logo-icon.png')),
                TextColumn::make('name')
                    ->label($isAr ? 'المتجر' : 'Shop')
                    ->description(fn (Shop $record): string => (string) ($record->slug ?: ''))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category')
                    ->label($isAr ? 'الفئة' : 'Category')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Shop::categoryOptions()[$state ?? 'cafe'] ?? ($state ?: 'cafe')),
                TextColumn::make('city')
                    ->label($isAr ? 'المدينة' : 'City')
                    ->description(fn (Shop $record): ?string => $record->country ?: null)
                    ->searchable(),
                TextColumn::make('phone')
                    ->label($isAr ? 'الهاتف' : 'Phone')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('email')
                    ->label($isAr ? 'البريد' : 'Email')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('branches_count')
                    ->counts('branches')
                    ->label($isAr ? 'الفروع' : 'Branches')
                    ->badge()
                    ->color('info')
                    ->sortable(),
                TextColumn::make('customers_count')
                    ->counts('customers')
                    ->label($isAr ? 'العملاء' : 'Clients')
                    ->badge()
                    ->color('success')
                    ->sortable(),
                TextColumn::make('loyalty_cards_count')
                    ->counts('loyaltyCards')
                    ->label($isAr ? 'البطاقات' : 'Cards')
                    ->badge()
                    ->color('primary')
                    ->sortable(),
                TextColumn::make('plan.name')
                    ->label($isAr ? 'الباقة' : 'Plan')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('status')
                    ->label($isAr ? 'الحالة' : 'Status')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label($isAr ? 'الحالة' : 'Status')
                    ->options([
                        'active' => __('Active'),
                        'inactive' => __('Inactive'),
                    ]),
                SelectFilter::make('category')
                    ->label($isAr ? 'الفئة' : 'Category')
                    ->options(fn () => Shop::categoryOptions()),
            ])
            ->recordActions([
                Action::make('open_shop_panel')
                    ->label($isAr ? 'لوحة المتجر' : 'Shop Panel')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('success')
                    ->url(fn (Shop $record): string => url("/shop/{$record->id}"))
                    ->openUrlInNewTab(),
                Action::make('join_page')
                    ->label($isAr ? 'صفحة الانضمام' : 'Join Page')
                    ->icon('heroicon-o-qr-code')
                    ->color('info')
                    ->url(fn (Shop $record): string => route('shop.join', $record->slug ?: $record->id))
                    ->openUrlInNewTab(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
