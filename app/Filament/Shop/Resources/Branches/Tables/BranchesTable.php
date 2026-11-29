<?php

namespace App\Filament\Shop\Resources\Branches\Tables;

use App\Models\Branch;
use App\Services\WalletPassService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BranchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('shop.name')
                    ->searchable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('address')
                    ->searchable(),
                TextColumn::make('nearby_message')
                    ->label(fn () => app()->getLocale() === 'ar' ? 'رسالة القرب' : 'Nearby Message')
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('phone')
                    ->searchable(),
                TextColumn::make('manager.name')
                    ->label('Branch Manager')
                    ->searchable(),
                TextColumn::make('status')
                    ->searchable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('sendNearbyAlert')
                    ->label(fn () => app()->getLocale() === 'ar' ? 'إرسال إشعار القرب' : 'Send Nearby Alert')
                    ->icon('heroicon-o-map-pin')
                    ->color('primary')
                    ->action(function (Branch $record, WalletPassService $walletService): void {
                        if (! $record->shop) {
                            return;
                        }

                        $res = $walletService->sendNearbyBranchAlert($record->shop, $record);
                        $isAr = app()->getLocale() === 'ar';

                        Notification::make()
                            ->title($isAr
                                ? "تم إرسال إشعار القرب لفرع {$record->name} (Apple: {$res['apple_sent']}، Google: {$res['google_sent']})"
                                : "Sent nearby alert for {$record->name} (Apple: {$res['apple_sent']}, Google: {$res['google_sent']})")
                            ->body($res['message'])
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
