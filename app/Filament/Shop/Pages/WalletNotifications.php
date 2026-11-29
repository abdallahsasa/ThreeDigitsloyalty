<?php

namespace App\Filament\Shop\Pages;

use App\Models\Branch;
use App\Models\LoyaltyCard;
use App\Models\WalletRegistration;
use App\Services\WalletPassService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class WalletNotifications extends Page
{
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-bell-alert';

    protected string $view = 'filament.shop.pages.wallet-notifications';

    public string $titleText = '';

    public string $messageText = '';

    public string $testEmail = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['Super Admin', 'Shop Owner', 'Branch Manager']) ?? false;
    }

    public static function getNavigationLabel(): string
    {
        return __('Wallet Notifications');
    }

    public function getTitle(): string
    {
        return __('Wallet Notifications');
    }

    public function mount(): void
    {
        $tenant = Filament::getTenant();
        $this->titleText = $tenant ? $tenant->name : 'ThreeDigits Loyalty';
        $this->testEmail = (string) (auth()->user()?->email ?? '');
    }

    public function syncBranchLocations(WalletPassService $walletService): void
    {
        $tenant = Filament::getTenant();
        if (! $tenant) {
            return;
        }

        $walletService->syncShopLocationsToGoogleClass((int) $tenant->id);

        $cards = LoyaltyCard::withoutGlobalScopes()
            ->with(['customer', 'shop', 'campaign'])
            ->where('shop_id', $tenant->id)
            ->get();

        $appleSent = 0;
        $googleSent = 0;
        foreach ($cards as $card) {
            $res = $walletService->sendPassNotification($card);
            $appleSent += $res['apple_sent'];
            if ($res['google_sent']) {
                $googleSent++;
            }
        }

        $isAr = app()->getLocale() === 'ar';
        Notification::make()
            ->title($isAr
                ? "تم تحديث إحداثيات الفروع على البطاقات (Apple: {$appleSent}، Google: {$googleSent})"
                : "Synced branch GPS locations to passes (Apple: {$appleSent}, Google: {$googleSent})")
            ->success()
            ->send();
    }

    public function sendTestEmail(): void
    {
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
                ->body($isAr
                    ? 'لن يتم إرسال رسائل حقيقية حتى تغيّر MAIL_MAILER=smtp وتدخل بيانات خادم البريد في ملف .env على السيرفر.'
                    : 'Real emails will not be delivered until you set MAIL_MAILER=smtp with your SMTP credentials in .env.')
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        try {
            $tenant = Filament::getTenant();
            $shopName = $tenant?->name ?? 'ThreeDigits Loyalty';

            Mail::raw(
                "This is a live SMTP test email from {$shopName} (ThreeDigits Loyalty).\nMailer: {$mailer}\nHost: " . config('mail.mailers.smtp.host'),
                function ($msg) use ($shopName) {
                    $msg->to(trim($this->testEmail))
                        ->subject("SMTP Test — {$shopName}");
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

    public function sendStampReminders(WalletPassService $walletService): void
    {
        $tenant = Filament::getTenant();
        $result = $walletService->sendStampCompletionReminders($tenant);

        $isAr = app()->getLocale() === 'ar';
        Notification::make()
            ->title($isAr
                ? "تم إرسال تذكير إكمال الأختام لـ {$result['cards']} بطاقة (Apple: {$result['apple_sent']}، Google: {$result['google_sent']})"
                : "Sent stamp reminders for {$result['cards']} cards (Apple: {$result['apple_sent']}, Google: {$result['google_sent']})")
            ->success()
            ->send();
    }

    public function sendBroadcast(WalletPassService $walletService): void
    {
        $this->validate([
            'titleText' => ['required', 'string', 'max:80'],
            'messageText' => ['required', 'string', 'max:240'],
        ]);

        $tenant = Filament::getTenant();
        $cards = LoyaltyCard::with(['customer', 'shop', 'campaign'])
            ->where('shop_id', $tenant->id)
            ->get();

        $appleTotal = 0;
        $googleTotal = 0;

        foreach ($cards as $card) {
            $result = $walletService->sendPassNotification($card, $this->titleText, $this->messageText);
            $appleTotal += $result['apple_sent'];
            if ($result['google_sent']) {
                $googleTotal++;
            }
        }

        $isAr = app()->getLocale() === 'ar';
        Notification::make()
            ->title($isAr
                ? "تم إرسال الإشعار (Apple: {$appleTotal}، Google: {$googleTotal})"
                : "Notification sent (Apple: {$appleTotal}, Google: {$googleTotal})")
            ->success()
            ->send();

        $this->messageText = '';
    }

    protected function getViewData(): array
    {
        $tenant = Filament::getTenant();
        $totalCards = $tenant ? LoyaltyCard::where('shop_id', $tenant->id)->count() : 0;
        $incompleteCards = $tenant
            ? LoyaltyCard::where('shop_id', $tenant->id)->where('reward_status', 'not_ready')->count()
            : 0;
        $appleDevices = $tenant
            ? WalletRegistration::whereHas('loyaltyCard', fn ($q) => $q->withoutGlobalScopes()->where('shop_id', $tenant->id))->count()
            : 0;
        $geoBranches = $tenant
            ? Branch::where('shop_id', $tenant->id)->whereNotNull('latitude')->whereNotNull('longitude')->count()
            : 0;

        $pendingJobs = 0;
        if (config('queue.default') === 'database' && Schema::hasTable('jobs')) {
            $pendingJobs = DB::table('jobs')->count();
        }

        return [
            'shop' => $tenant,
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
