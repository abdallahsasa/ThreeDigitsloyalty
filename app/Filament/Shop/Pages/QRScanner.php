<?php

namespace App\Filament\Shop\Pages;

use App\Models\LoyaltyCard;
use App\Services\RewardLogicService;
use Exception;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;

class QRScanner extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-qr-code';

    protected string $view = 'filament.shop.pages.q-r-scanner';

    public static function getNavigationLabel(): string
    {
        return __('QR Scanner');
    }

    public function getTitle(): string
    {
        return __('QR Scanner');
    }

    public ?string $token = null;

    public ?string $phone = null;

    public ?LoyaltyCard $scannedCard = null;

    #[Url(as: 'onboarding')]
    public bool $fromOnboarding = false;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('token')
                    ->label(__('Scan QR Code'))
                    ->autofocus()
                    ->placeholder('e.g. sKSwXjvQ8M...')
                    ->helperText(__('Click here and scan the customer QR code.'))
                    ->suffixAction(
                        Action::make('searchByToken')
                            ->icon('heroicon-m-magnifying-glass')
                            ->action(fn () => $this->searchCard())
                    ),
            ]);
    }

    /**
     * Live autocomplete suggestions for the Shop Owner's phone/name search box.
     *
     * @return array<int, array{card_id: int, name: string, phone: string, campaign: string, stamps: string, is_ready: bool, is_birthday: bool}>
     */
    public function getPhoneSuggestionsProperty(): array
    {
        $tenant = Filament::getTenant();
        if (! $tenant) {
            return [];
        }

        $rawQuery = trim((string) $this->phone);
        $digitsOnly = ltrim((string) preg_replace('/\D+/', '', $rawQuery), '0');

        $cardsQuery = LoyaltyCard::with(['customer', 'campaign'])
            ->where('shop_id', $tenant->id);

        if ($rawQuery !== '') {
            $cardsQuery->whereHas('customer', function ($q) use ($rawQuery, $digitsOnly) {
                $q->where('phone', 'like', "%{$rawQuery}%")
                    ->orWhere('name', 'like', "%{$rawQuery}%");

                if ($digitsOnly !== '' && strlen($digitsOnly) >= 2) {
                    $q->orWhere('phone', 'like', "%{$digitsOnly}%");
                }
            });
        }

        return $cardsQuery
            ->orderByDesc('last_activity_date')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(function (LoyaltyCard $card): array {
                $req = max(1, (int) ($card->campaign?->required_purchases_count ?? 1));

                return [
                    'card_id' => $card->id,
                    'name' => $card->customer?->name ?? 'Customer',
                    'phone' => $card->customer?->phone ?? '',
                    'campaign' => $card->campaign?->name ?? 'Loyalty Card',
                    'stamps' => "{$card->current_stamps_count} / {$req}",
                    'is_ready' => $card->reward_status === 'ready',
                    'is_birthday' => (bool) $card->customer?->isBirthdayToday(),
                ];
            })
            ->all();
    }

    public function selectCard(int $cardId): void
    {
        $tenant = Filament::getTenant();
        if (! $tenant) {
            return;
        }

        $card = LoyaltyCard::with([
            'customer',
            'campaign',
            'transactions' => fn ($q) => $q->with('branch')->latest()->take(5),
        ])
            ->where('shop_id', $tenant->id)
            ->find($cardId);

        if (! $card) {
            return;
        }

        $this->scannedCard = $card;
        $this->phone = $card->customer?->phone ?? '';
    }

    public function lookup(): void
    {
        if (filled($this->token)) {
            $this->searchCard();

            return;
        }

        if (filled($this->phone)) {
            $this->searchCardByPhone();

            return;
        }

        Notification::make()
            ->title(app()->getLocale() === 'ar' ? 'أدخل رمز البطاقة أو رقم الجوال أولاً' : 'Enter a QR token or phone number first')
            ->warning()
            ->send();
    }

    public function searchCard(): void
    {
        if (! filled($this->token)) {
            return;
        }

        $rawToken = trim((string) $this->token);
        if (str_contains($rawToken, '/card/')) {
            $path = parse_url($rawToken, PHP_URL_PATH) ?: $rawToken;
            $rawToken = trim((string) basename($path));
        }

        $tenant = Filament::getTenant();

        $this->scannedCard = LoyaltyCard::with(['customer', 'campaign', 'transactions' => fn ($q) => $q->with('branch')->latest()->take(5)])
            ->where('token', $rawToken)
            ->where('shop_id', $tenant->id)
            ->first();

        if (! $this->scannedCard) {
            Notification::make()
                ->title(app()->getLocale() === 'ar' ? 'لم يتم العثور على البطاقة' : 'Card not found')
                ->danger()
                ->send();
        } else {
            Notification::make()
                ->title(app()->getLocale() === 'ar' ? 'تم تحميل البطاقة بنجاح' : 'Card loaded successfully')
                ->success()
                ->send();
        }
    }

    public function searchCardByPhone(): void
    {
        if (! filled($this->phone)) {
            return;
        }

        $tenant = Filament::getTenant();
        $rawPhone = trim((string) $this->phone);
        $digitsOnly = ltrim((string) preg_replace('/\D+/', '', $rawPhone), '0');

        $this->scannedCard = LoyaltyCard::with(['customer', 'campaign', 'transactions' => fn ($q) => $q->with('branch')->latest()->take(5)])
            ->where('shop_id', $tenant->id)
            ->whereHas('customer', function ($q) use ($rawPhone, $digitsOnly) {
                $q->where('phone', $rawPhone)
                    ->orWhere('phone', 'like', "%{$rawPhone}%");

                if ($digitsOnly !== '' && strlen($digitsOnly) >= 4) {
                    $q->orWhere('phone', 'like', "%{$digitsOnly}%");
                }
            })
            ->latest()
            ->first();

        if (! $this->scannedCard) {
            Notification::make()
                ->title(app()->getLocale() === 'ar' ? 'لم يتم العثور على بطاقة لهذا الرقم في متجرك' : 'No active card found for this phone number in your shop')
                ->danger()
                ->send();
        } else {
            $this->phone = $this->scannedCard->customer?->phone ?? $this->phone;
            Notification::make()
                ->title(app()->getLocale() === 'ar' ? 'تم تحميل البطاقة بنجاح' : 'Card loaded successfully')
                ->success()
                ->send();
        }
    }

    public function addPurchase(RewardLogicService $service): void
    {
        if (! $this->scannedCard) {
            return;
        }

        try {
            $card = $service->addPurchase(
                $this->scannedCard,
                auth()->user(),
                auth()->user()->branch
            );
            $this->scannedCard = $card->load(['customer', 'campaign', 'transactions' => fn ($q) => $q->with('branch')->latest()->take(5)]);

            Notification::make()
                ->title(app()->getLocale() === 'ar' ? 'تمت إضافة الختم بنجاح' : 'Stamp added successfully')
                ->success()
                ->send();

            if ($this->fromOnboarding && ($tenant = Filament::getTenant())) {
                $this->redirect(url("/shop/{$tenant->id}/getting-started"));
            }
        } catch (Exception $e) {
            Notification::make()
                ->title($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function redeemReward(RewardLogicService $service): void
    {
        if (! $this->scannedCard) {
            return;
        }

        try {
            $card = $service->redeemReward(
                $this->scannedCard,
                auth()->user(),
                auth()->user()->branch
            );
            $this->scannedCard = $card->load(['customer', 'campaign', 'transactions' => fn ($q) => $q->with('branch')->latest()->take(5)]);

            Notification::make()
                ->title(app()->getLocale() === 'ar' ? 'تم استبدال المكافأة بنجاح' : 'Reward redeemed successfully')
                ->success()
                ->send();
        } catch (Exception $e) {
            Notification::make()
                ->title($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function clearCard(): void
    {
        $this->token = null;
        $this->phone = null;
        $this->scannedCard = null;
        $this->form->fill();
    }
}
