<?php

namespace App\Filament\Resources\WalletRegistrations;

use App\Models\WalletRegistration;
use App\Services\WalletPassService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class WalletRegistrationResource extends Resource
{
    protected static ?string $model = WalletRegistration::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static ?int $navigationSort = 15;

    public static function getNavigationGroup(): ?string
    {
        return __('Loyalty Operations');
    }

    public static function getNavigationLabel(): string
    {
        return __('Wallet Devices');
    }

    public static function getModelLabel(): string
    {
        return __('Wallet Device');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Wallet Devices');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('loyaltyCard.shop.name')->label('Shop')->searchable(),
                TextColumn::make('loyaltyCard.customer.name')->label('Customer')->searchable(),
                TextColumn::make('loyaltyCard.customer.phone')->label('Phone')->searchable(),
                TextColumn::make('serial_number')->label('Card Token')->limit(14)->searchable(),
                TextColumn::make('device_library_identifier')->label('Apple Device')->limit(16),
                TextColumn::make('updated_at')->label('Last Sync')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('shop')
                    ->label('Shop')
                    ->relationship('loyaltyCard.shop', 'name'),
            ])
            ->recordActions([
                Action::make('push_to_device')
                    ->label(fn () => app()->getLocale() === 'ar' ? 'إرسال تنبيه' : 'Send Push')
                    ->icon('heroicon-o-bell-alert')
                    ->color('primary')
                    ->form([
                        TextInput::make('title')
                            ->label(fn () => app()->getLocale() === 'ar' ? 'العنوان' : 'Title')
                            ->default(fn (WalletRegistration $record) => $record->loyaltyCard?->shop?->name ?? 'ThreeDigits Loyalty')
                            ->required()
                            ->maxLength(80),
                        Textarea::make('message')
                            ->label(fn () => app()->getLocale() === 'ar' ? 'الرسالة' : 'Message')
                            ->required()
                            ->maxLength(240),
                    ])
                    ->action(function (WalletRegistration $record, array $data, WalletPassService $walletService): void {
                        $card = $record->loyaltyCard()->withoutGlobalScopes()->with(['customer', 'shop', 'campaign'])->first();
                        if (! $card) {
                            return;
                        }

                        $res = $walletService->sendPassNotification($card, $data['title'], $data['message']);
                        $isAr = app()->getLocale() === 'ar';

                        Notification::make()
                            ->title($isAr
                                ? "تم دفع الإشعار للجهاز (Apple: {$res['apple_sent']})"
                                : "Push sent to device (Apple: {$res['apple_sent']})")
                            ->success()
                            ->send();
                    }),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => \App\Filament\Resources\WalletRegistrations\Pages\ListWalletRegistrations::route('/'),
        ];
    }
}
