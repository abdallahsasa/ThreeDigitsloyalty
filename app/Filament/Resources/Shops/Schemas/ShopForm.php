<?php

namespace App\Filament\Resources\Shops\Schemas;

use App\Models\Shop;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ShopForm
{
    public static function configure(Schema $schema): Schema
    {
        $isAr = app()->getLocale() === 'ar';

        return $schema
            ->components([
                Section::make($isAr ? 'معلومات المتجر والتواصل' : 'Shop Info & Contact')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label($isAr ? 'اسم المتجر' : 'Shop Name')
                            ->required(),
                        TextInput::make('slug')
                            ->label($isAr ? 'الرابط المختصر (Slug)' : 'Slug')
                            ->helperText($isAr
                                ? 'اتركه فارغاً للتوليد التلقائي من اسم المتجر (يُستخدم في /join/{slug}).'
                                : 'Leave blank to auto-generate from shop name (used in /join/{slug}).')
                            ->unique(ignoreRecord: true),
                        Select::make('category')
                            ->label($isAr ? 'فئة المتجر' : 'Shop Category')
                            ->options(fn () => Shop::categoryOptions())
                            ->default('cafe'),
                        Select::make('default_language')
                            ->label($isAr ? 'اللغة الافتراضية' : 'Default Language')
                            ->options([
                                'ar' => 'العربية (ar)',
                                'en' => 'English (en)',
                            ])
                            ->required()
                            ->default('ar'),
                        TextInput::make('phone')
                            ->label($isAr ? 'رقم الهاتف' : 'Phone')
                            ->tel(),
                        TextInput::make('email')
                            ->label($isAr ? 'البريد الإلكتروني' : 'Email address')
                            ->email(),
                        TextInput::make('address')
                            ->label($isAr ? 'العنوان' : 'Address')
                            ->columnSpanFull(),
                        TextInput::make('country')
                            ->label($isAr ? 'الدولة' : 'Country'),
                        TextInput::make('city')
                            ->label($isAr ? 'المدينة' : 'City'),
                    ]),

                Section::make($isAr ? 'الهوية البصرية والشعار وألوان البطاقة' : 'Branding, Logo & Card Colors')
                    ->columns(3)
                    ->schema([
                        FileUpload::make('logo')
                            ->label($isAr ? 'شعار المتجر' : 'Shop Logo')
                            ->disk('uploads')
                            ->directory('shops')
                            ->image()
                            ->imagePreviewHeight('120')
                            ->maxSize(2048)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->getUploadedFileNameForStorageUsing(
                                fn (\Illuminate\Http\UploadedFile $file): string => 'shop-' . time() . '-' . \Illuminate\Support\Str::random(10) . '.' . $file->extension()
                            )
                            ->columnSpanFull(),
                        ColorPicker::make('card_bg_color')
                            ->label($isAr ? 'اللون الأساسي للبطاقة' : 'Card Primary Color')
                            ->default('#743EE2'),
                        ColorPicker::make('card_accent_color')
                            ->label($isAr ? 'اللون الثانوي للبطاقة' : 'Card Accent Color')
                            ->default('#3B42D5'),
                        ColorPicker::make('card_text_color')
                            ->label($isAr ? 'لون النص على البطاقة' : 'Card Text Color')
                            ->default('#FFFFFF'),
                    ]),

                Section::make($isAr ? 'الاشتراك والحالة' : 'Subscription & Status')
                    ->columns(2)
                    ->schema([
                        Select::make('plan_id')
                            ->label($isAr ? 'الباقة' : 'Plan')
                            ->relationship('plan', 'name'),
                        Select::make('status')
                            ->label($isAr ? 'الحالة' : 'Status')
                            ->options([
                                'active' => __('Active'),
                                'inactive' => __('Inactive'),
                            ])
                            ->required()
                            ->default('active'),
                    ]),
            ]);
    }
}
