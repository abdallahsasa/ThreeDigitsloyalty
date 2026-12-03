<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Models\LoyaltyCard;
use App\Models\Scopes\ShopIsolationScope;
use App\Models\Shop;
use App\Models\WalletRegistration;
use App\Services\WalletPassService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class WalletNotifications extends Page
{
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?int $navigationSort = 14;

    protected static ?string $slug = 'wallet-notifications';

    protected string $view = 'filament.pages.wallet-notifications';

    public string $selectedShopId = 'all';

    public ?int $selectedBranchId = null;

    public string $titleText = 'ThreeDigits Loyalty';

    public string $messageText = '';

    public string $nearbyMessageText = '';

    public string $testEmail = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('Super Admin') ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Loyalty Operations');
    }

    public static function getNavigationLabel(): string
    {
        return __('Wallet Notifications');
    }

    public function getTitle(): string
    {
        return app()->getLocale() === 'ar'
            ? 'إدارة إشعارات المحفظة والتنبيهات (جميع المتاجر)'
            : 'Platform Wallet & Location Notifications';
    }

    public function mount(): void
    {
        $this->testEmail = (string) (auth()->user()?->email ?? '');
    }

    public function updatedSelectedShopId(string $value): void
    {
        if ($value !== 'all' && ctype_digit($value)) {
            $shop = Shop::find((int) $value);
            if ($shop) {
                $this->titleText = $shop->name;
                $branch = Branch::withoutGlobalScope(ShopIsolationScope::class)
                    ->where('shop_id', $shop->id)
                    ->where('status', 'active')
                    ->first();
                $this->selectedBranchId = $branch?->id;
                $this->nearbyMessageText = (string) ($branch?->nearby_message ?? '');

                return;
            }
        }

        $this->titleText = 'ThreeDigits Loyalty';
        $this->selectedBranchId = null;
        $this->nearbyMessageText = '';
    }

    public function updatedSelectedBranchId($value): void
    {
        if (! $value) {
            return;
        }

        $branch = Branch::withoutGlobalScope(ShopIsolationScope::class)->find((int) $value);
        if (filled($branch?->nearby_message)) {
            $this->nearbyMessageText = (string) $branch->nearby_message;
        }
    }

    public function applyBroadcastTemplate(string $templateKey): void
    {
        $shopName = ($this->selectedShopId !== 'all' && ctype_digit($this->selectedShopId))
            ? (Shop::where('id', (int) $this->selectedShopId)->value('name') ?? '')
            : '';
        $templates = \App\Support\NotificationTemplates::broadcast($shopName);
        if (! isset($templates[$templateKey])) {
            return;
        }

        $this->titleText = $templates[$templateKey]['title'];
        $this->messageText = $templates[$templateKey]['message'];
    }

    public function applyNearbyTemplate(string $templateKey): void
    {
        $shopName = ($this->selectedShopId !== 'all' && ctype_digit($this->selectedShopId))
            ? (Shop::where('id', (int) $this->selectedShopId)->value('name') ?? '')
            : '';
        $templates = \App\Support\NotificationTemplates::nearby($shopName);
        if (! isset($templates[$templateKey])) {
            return;
        }

        $this->nearbyMessageText = $templates[$templateKey]['message'];
    }

    /**
     * @return Collection<int, Shop>
     */
    protected function resolveTargetShops(): Collection
    {
        if ($this->selectedShopId !== 'all' && ctype_digit($this->selectedShopId)) {
            return Shop::where('id', (int) $this->selectedShopId)->get();
        }

        return Shop::where('status', 'active')->get();
    }

    public function sendLocationNotification(WalletPassService $walletService): void
    {
        abort_unless(static::canAccess(), 403);

        $shops = $this->resolveTargetShops();
        $totalCards = 0;
        $appleSent = 0;
        $appleFailed = 0;
        $lastError = null;
        $googleSent = 0;
        $lastMessage = '';

        $customNearby = trim($this->nearbyMessageText);

        foreach ($shops as $shop) {
            $branch = null;
            if ($shops->count() === 1 && $this->selectedBranchId) {
                $branch = Branch::withoutGlobalScope(ShopIsolationScope::class)
                    ->where('shop_id', $shop->id)
                    ->find($this->selectedBranchId);
            } else {
                $branch = Branch::withoutGlobalScope(ShopIsolationScope::class)
                    ->where('shop_id', $shop->id)
                    ->where('status', 'active')
                    ->first();
            }

            if ($branch && $customNearby !== '' && $branch->nearby_message !== $customNearby) {
                $branch->updateQuietly(['nearby_message' => mb_substr($customNearby, 0, 160)]);
                $branch->refresh();
            }

            $res = $walletService->sendNearbyBranchAlert($shop, $branch);
            $totalCards += $res['cards'];
            $appleSent += $res['apple_sent'];
            $appleFailed += $res['apple_failed'] ?? 0;
            if (!empty($res['apple_error'])) {
                $lastError = $res['apple_error'];
            }
            $googleSent += $res['google_sent'];
            $lastMessage = $res['message'];
        }

        $isAr = app()->getLocale() === 'ar';

        if ($appleFailed > 0 && $appleSent === 0) {
            Notification::make()
                ->title($isAr
                    ? "فشل دفع إشعار Apple APNs ({$appleFailed} جهاز)"
                    : "Apple APNs push failed ({$appleFailed} device)")
                ->body((string) $lastError)
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->title($isAr
                ? "تم إرسال إشعار القرب لـ {$totalCards} بطاقة (Apple: {$appleSent}، Google: {$googleSent})"
                : "Sent nearby location notification to {$totalCards} cards (Apple: {$appleSent}, Google: {$googleSent})")
            ->body($shops->count() === 1 ? $lastMessage : null)
            ->success()
            ->send();
    }

    public function syncBranchLocations(WalletPassService $walletService): void
    {
        abort_unless(static::canAccess(), 403);

        $shops = $this->resolveTargetShops();
        $appleSent = 0;
        $googleSent = 0;

        foreach ($shops as $shop) {
            $walletService->syncShopLocationsToGoogleClass((int) $shop->id);

            $cards = LoyaltyCard::withoutGlobalScope(ShopIsolationScope::class)
                ->with(['customer', 'shop', 'campaign'])
                ->where('shop_id', $shop->id)
                ->get();

            foreach ($cards as $card) {
                $res = $walletService->sendPassNotification($card);
                $appleSent += $res['apple_sent'];
                if ($res['google_sent']) {
                    $googleSent++;
                }
            }
        }

        $isAr = app()->getLocale() === 'ar';
        Notification::make()
            ->title($isAr
                ? "تمت مزامنة إحداثيات الفروع (Apple: {$appleSent}، Google: {$googleSent})"
                : "Synced branch GPS coordinates (Apple: {$appleSent}, Google: {$googleSent})")
            ->success()
            ->send();
    }

    public function sendStampReminders(WalletPassService $walletService): void
    {
        abort_unless(static::canAccess(), 403);

        $shops = $this->resolveTargetShops();
        $cardsTotal = 0;
        $appleTotal = 0;
        $googleTotal = 0;

        foreach ($shops as $shop) {
            $res = $walletService->sendStampCompletionReminders($shop);
            $cardsTotal += $res['cards'];
            $appleTotal += $res['apple_sent'];
            $googleTotal += $res['google_sent'];
        }

        $isAr = app()->getLocale() === 'ar';
        Notification::make()
            ->title($isAr
                ? "تم إرسال تذكير إكمال الأختام لـ {$cardsTotal} بطاقة (Apple: {$appleTotal}، Google: {$googleTotal})"
                : "Sent stamp reminders for {$cardsTotal} cards (Apple: {$appleTotal}, Google: {$googleTotal})")
            ->success()
            ->send();
    }

    public function sendBroadcast(WalletPassService $walletService): void
    {
        abort_unless(static::canAccess(), 403);

        $this->validate([
            'titleText' => ['required', 'string', 'max:80'],
            'messageText' => ['required', 'string', 'max:240'],
        ]);

        $shopIds = $this->resolveTargetShops()->pluck('id');
        $cards = LoyaltyCard::withoutGlobalScope(ShopIsolationScope::class)
            ->with(['customer', 'shop', 'campaign'])
            ->whereIn('shop_id', $shopIds)
            ->get();

        $appleTotal = 0;
        $googleTotal = 0;

        foreach ($cards as $card) {
            $res = $walletService->sendPassNotification($card, $this->titleText, $this->messageText);
            $appleTotal += $res['apple_sent'];
            if ($res['google_sent']) {
                $googleTotal++;
            }
        }

        $isAr = app()->getLocale() === 'ar';
        Notification::make()
            ->title($isAr
                ? "تم إرسال الإشعار لـ {$cards->count()} بطاقة (Apple: {$appleTotal}، Google: {$googleTotal})"
                : "Broadcast sent to {$cards->count()} cards (Apple: {$appleTotal}, Google: {$googleTotal})")
            ->success()
            ->send();

        $this->messageText = '';
    }

    public function sendTestEmail(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->validate([
            'testEmail' => ['required', 'email'],
        ]);

        $isAr = app()->getLocale() === 'ar';
        $mailer = (string) config('mail.default', 'log');

        if (in_array($mailer, ['log', 'array'], true)) {
            Notification::make()
                ->title($isAr
                    ? "تنبيه: إعداد MAIL_MAILER مضبوط حالياً على '{$mailer}' في ملف .env!"
                    : "Warning: MAIL_MAILER is set to '{$mailer}' in .env!")
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        try {
            Mail::raw(
                "Live SMTP test email from ThreeDigits Loyalty Admin Panel.\nMailer: {$mailer}\nHost: " . config('mail.mailers.smtp.host'),
                function ($msg) {
                    $msg->to(trim($this->testEmail))
                        ->subject('SMTP Test — ThreeDigits Loyalty Admin');
                }
            );

            Notification::make()
                ->title($isAr
                    ? "تم إرسال البريد التجريبي بنجاح إلى {$this->testEmail}"
                    : "Test email sent successfully to {$this->testEmail}")
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title($isAr ? 'فشل إرسال البريد (خطأ SMTP)' : 'SMTP Email Failed')
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }

    protected function getViewData(): array
    {
        $shops = Shop::orderBy('name')->get();
        $targetShopIds = $this->resolveTargetShops()->pluck('id');

        $branches = ($this->selectedShopId !== 'all' && ctype_digit($this->selectedShopId))
            ? Branch::withoutGlobalScope(ShopIsolationScope::class)
                ->where('shop_id', (int) $this->selectedShopId)
                ->where('status', 'active')
                ->get()
            : collect();

        $totalCards = LoyaltyCard::withoutGlobalScope(ShopIsolationScope::class)->whereIn('shop_id', $targetShopIds)->count();
        $incompleteCards = LoyaltyCard::withoutGlobalScope(ShopIsolationScope::class)
            ->whereIn('shop_id', $targetShopIds)
            ->where('reward_status', 'not_ready')
            ->count();
        $appleDevices = WalletRegistration::whereHas(
            'loyaltyCard',
            fn ($q) => $q->withoutGlobalScope(ShopIsolationScope::class)->whereIn('shop_id', $targetShopIds)
        )->count();
        $geoBranches = Branch::withoutGlobalScope(ShopIsolationScope::class)
            ->whereIn('shop_id', $targetShopIds)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->count();

        $pendingJobs = 0;
        if (config('queue.default') === 'database' && Schema::hasTable('jobs')) {
            $pendingJobs = DB::table('jobs')->count();
        }

        $activeShopName = ($this->selectedShopId !== 'all' && ctype_digit($this->selectedShopId))
            ? ($shops->firstWhere('id', (int) $this->selectedShopId)?->name ?? '')
            : '';

        return [
            'shops' => $shops,
            'branches' => $branches,
            'broadcastTemplates' => \App\Support\NotificationTemplates::broadcast($activeShopName),
            'nearbyTemplates' => \App\Support\NotificationTemplates::nearby($activeShopName),
            'totalCards' => $totalCards,
            'incompleteCards' => $incompleteCards,
            'appleDevices' => $appleDevices,
            'geoBranches' => $geoBranches,
            'mailMailer' => (string) config('mail.default', 'log'),
            'mailHost' => (string) config('mail.mailers.smtp.host', ''),
            'queueConnection' => (string) config('queue.default', 'sync'),
            'pendingJobs' => $pendingJobs,
        ];
    }
}
