<?php

namespace App\Filament\Shop\Resources\Branches\Schemas;

use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class BranchForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Hidden::make('shop_id')
                    ->default(fn () => Filament::getTenant()?->id)
                    ->required(),
                TextInput::make('name')
                    ->required(),
                FileUpload::make('image')
                    ->disk('uploads')
                    ->directory('branches')
                    ->image()
                    ->maxSize(2048)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->getUploadedFileNameForStorageUsing(
                        fn (\Illuminate\Http\UploadedFile $file): string => 'branch-' . time() . '-' . \Illuminate\Support\Str::random(10) . '.' . $file->extension()
                    ),
                TextInput::make('address'),
                Hidden::make('latitude')
                    ->dehydrated(true),
                Hidden::make('longitude')
                    ->dehydrated(true),
                View::make('filament.shop.components.branch-map-picker')
                    ->columnSpanFull(),
                Select::make('nearby_template')
                    ->label(fn () => app()->getLocale() === 'ar' ? 'قالب جاهز لرسالة القرب (اختياري)' : 'Quick Nearby Message Template (optional)')
                    ->placeholder(fn () => app()->getLocale() === 'ar' ? 'اختر قالباً جاهزاً أو اكتب رسالتك بالأسفل...' : 'Choose a ready template or write custom text below...')
                    ->options(fn () => \App\Support\NotificationTemplates::nearbySelectOptions(Filament::getTenant()?->name ?? ''))
                    ->dehydrated(false)
                    ->live()
                    ->afterStateUpdated(function (?string $state, callable $set): void {
                        if (! $state) {
                            return;
                        }
                        $templates = \App\Support\NotificationTemplates::nearby(Filament::getTenant()?->name ?? '');
                        if (isset($templates[$state])) {
                            $set('nearby_message', $templates[$state]['message']);
                        }
                    }),
                TextInput::make('nearby_message')
                    ->label(fn () => app()->getLocale() === 'ar' ? 'رسالة القرب (شاشة القفل)' : 'Nearby Lock-Screen Message')
                    ->maxLength(120)
                    ->placeholder('أنت بالقرب من فرعنا! تعال وأكمل أختامك واحصل على خصمك.')
                    ->helperText(fn () => app()->getLocale() === 'ar'
                        ? 'تظهر تلقائياً على شاشة قفل العميل عند اقترابه من الفرع (بحد أقصى 120 حرفاً).'
                        : 'Shown automatically on customer lock screen when near this branch (max 120 chars).'),
                TextInput::make('phone')
                    ->tel(),
                Select::make('manager_id')
                    ->label('Branch Manager')
                    ->relationship(
                        'manager',
                        'name',
                        fn (Builder $query) => $query->where('shop_id', Filament::getTenant()?->id)
                    )
                    ->searchable()
                    ->preload(),
                Select::make('status')
                    ->options([
                        'active' => __('Active'),
                        'inactive' => __('Inactive'),
                    ])
                    ->required()
                    ->default('active'),
            ]);
    }
}
