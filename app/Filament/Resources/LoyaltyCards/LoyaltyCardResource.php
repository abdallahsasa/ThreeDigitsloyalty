<?php

namespace App\Filament\Resources\LoyaltyCards;

use App\Models\LoyaltyCard;
use App\Services\WalletPassService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class LoyaltyCardResource extends Resource
{
    protected static ?string $model = LoyaltyCard::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-credit-card';

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): ?string
    {
        return __('Loyalty Operations');
    }

    public static function getNavigationLabel(): string
    {
        return __('Loyalty Cards');
    }

    public static function getModelLabel(): string
    {
        return __('Loyalty Card');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Loyalty Cards');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('shop_id')->relationship('shop', 'name')->searchable()->preload()->required(),
            Select::make('customer_id')->relationship('customer', 'name')->searchable()->preload()->required(),
            Select::make('campaign_id')->relationship('campaign', 'name')->searchable()->preload()->required(),
            TextInput::make('token')->required(),
            TextInput::make('current_stamps_count')->numeric()->default(0)->required(),
            Select::make('reward_status')->options([
                'not_ready' => __('Not Ready'),
                'ready' => __('Ready to Redeem'),
                'redeemed' => __('Redeemed'),
                'expired' => __('Expired'),
            ])->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('shop.name')->label('Shop')->searchable()->sortable(),
                TextColumn::make('customer.name')->label('Customer')->searchable(),
                TextColumn::make('customer.phone')->label('Phone')->searchable(),
                TextColumn::make('campaign.name')->label('Campaign')->searchable(),
                TextColumn::make('current_stamps_count')
                    ->label('Stamps')
                    ->formatStateUsing(fn ($state, $record) => "{$state} / " . ($record->campaign?->required_purchases_count ?? '-'))
                    ->sortable(),
                TextColumn::make('reward_status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'ready' => 'success',
                        'not_ready' => 'warning',
                        'redeemed' => 'info',
                        default => 'danger',
                    }),
                TextColumn::make('wallet_registrations_count')
                    ->counts('walletRegistrations')
                    ->label('Apple Devices'),
                TextColumn::make('last_activity_date')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('shop_id')->relationship('shop', 'name')->label('Shop'),
                SelectFilter::make('reward_status')->options([
                    'not_ready' => __('Not Ready'),
                    'ready' => __('Ready to Redeem'),
                    'redeemed' => __('Redeemed'),
                    'expired' => __('Expired'),
                ]),
            ])
            ->recordActions([
                Action::make('send_wallet_push')
                    ->label(fn () => app()->getLocale() === 'ar' ? 'إرسال إشعار' : 'Notify')
                    ->icon('heroicon-o-bell-alert')
                    ->color('primary')
                    ->form([
                        TextInput::make('title')
                            ->label(fn () => app()->getLocale() === 'ar' ? 'عنوان الإشعار' : 'Title')
                            ->default(fn (LoyaltyCard $record) => $record->shop?->name ?? 'ThreeDigits Loyalty')
                            ->required()
                            ->maxLength(80),
                        Textarea::make('message')
                            ->label(fn () => app()->getLocale() === 'ar' ? 'نص الرسالة' : 'Message')
                            ->required()
                            ->maxLength(240),
                    ])
                    ->action(function (LoyaltyCard $record, array $data, WalletPassService $walletService): void {
                        $record->loadMissing(['customer', 'shop', 'campaign']);
                        $res = $walletService->sendPassNotification($record, $data['title'], $data['message']);
                        $isAr = app()->getLocale() === 'ar';

                        Notification::make()
                            ->title($isAr
                                ? "تم إرسال الإشعار للبطاقة (Apple: {$res['apple_sent']}، Google: " . ($res['google_sent'] ? 1 : 0) . ')'
                                : "Notification sent (Apple: {$res['apple_sent']}, Google: " . ($res['google_sent'] ? 1 : 0) . ')')
                            ->success()
                            ->send();
                    }),
                Action::make('view_pass')
                    ->label(__('View QR'))
                    ->icon('heroicon-o-qr-code')
                    ->url(fn (LoyaltyCard $record): string => route('loyalty-card.show', $record->token))
                    ->openUrlInNewTab(),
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
            'index' => \App\Filament\Resources\LoyaltyCards\Pages\ListLoyaltyCards::route('/'),
            'create' => \App\Filament\Resources\LoyaltyCards\Pages\CreateLoyaltyCard::route('/create'),
            'edit' => \App\Filament\Resources\LoyaltyCards\Pages\EditLoyaltyCard::route('/{record}/edit'),
        ];
    }
}
