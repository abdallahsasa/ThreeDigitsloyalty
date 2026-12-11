<?php

namespace App\Filament\Resources\Shops\Pages;

use App\Filament\Resources\Shops\ShopResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditShop extends EditRecord
{
    protected static string $resource = ShopResource::class;

    protected function getHeaderActions(): array
    {
        $isAr = app()->getLocale() === 'ar';

        return [
            Action::make('open_shop_panel')
                ->label($isAr ? 'فتح لوحة المتجر' : 'Open Shop Dashboard')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('success')
                ->url(fn (): string => url("/shop/{$this->record->id}"))
                ->openUrlInNewTab(),
            Action::make('open_join_page')
                ->label($isAr ? 'صفحة انضمام العملاء' : 'Customer Join Page')
                ->icon('heroicon-o-qr-code')
                ->color('info')
                ->url(fn (): string => route('shop.join', $this->record->slug ?: $this->record->id))
                ->openUrlInNewTab(),
            Action::make('open_poster')
                ->label($isAr ? 'بوستر QR للطباعة' : 'Printable QR Poster')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn (): string => route('shop.join.poster', $this->record->slug ?: $this->record->id))
                ->openUrlInNewTab(),
            DeleteAction::make(),
        ];
    }
}
