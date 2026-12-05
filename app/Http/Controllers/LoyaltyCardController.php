<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyCard;
use App\Models\Scopes\ShopIsolationScope;
use App\Services\WalletPassService;

class LoyaltyCardController extends Controller
{
    public function show($token, WalletPassService $walletService)
    {
        $card = $this->findCardByToken((string) $token);

        $qrUrl = route('loyalty-card.show', $token);
        $appleConfigured = $walletService->isAppleWalletConfigured();
        $googleConfigured = $walletService->isGoogleWalletConfigured();

        return view('loyalty-card.show', compact('card', 'qrUrl', 'appleConfigured', 'googleConfigured'));
    }

    public function manifest(string $token, WalletPassService $walletService)
    {
        $card = $this->findCardByToken($token);
        $cardUrl = route('loyalty-card.show', $token);

        return response()
            ->json($walletService->buildWebAppManifest($card, $cardUrl))
            ->header('Content-Type', 'application/manifest+json');
    }

    public function applePassPayload(string $token, WalletPassService $walletService)
    {
        $card = $this->findCardByToken($token);
        $qrUrl = route('loyalty-card.show', $token);

        return response()->json($walletService->buildApplePassPayload($card, $qrUrl));
    }

    public function downloadApplePass(string $token, WalletPassService $walletService)
    {
        $card = $this->findCardByToken($token);
        $qrUrl = route('loyalty-card.show', $token);
        $pkpassBinary = $walletService->generateApplePkpass($card, $qrUrl);

        return response($pkpassBinary, 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => 'attachment; filename="threedigits-' . $card->token . '.pkpass"',
            'Content-Length' => strlen($pkpassBinary),
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    public function redirectToGoogleWallet(string $token, WalletPassService $walletService)
    {
        $card = $this->findCardByToken($token);
        $qrUrl = route('loyalty-card.show', $token);
        $saveUrl = $walletService->generateGoogleWalletSaveUrl($card, $qrUrl);

        return redirect()->away($saveUrl);
    }

    public function walletStripImage(string $token, WalletPassService $walletService)
    {
        $card = $this->findCardByToken($token);
        $pngBinary = $walletService->renderStampStripPng($card, 1032, 336);

        return response($pngBinary, 200, [
            'Content-Type' => 'image/png',
            'Content-Length' => strlen($pngBinary),
            'Cache-Control' => 'public, max-age=60',
        ]);
    }

    public function walletLogoImage(string $token, WalletPassService $walletService)
    {
        $card = $this->findCardByToken($token);
        $pngBinary = $walletService->renderGoogleProgramLogoPng($card, 320, 320);

        return response($pngBinary, 200, [
            'Content-Type' => 'image/png',
            'Content-Length' => strlen($pngBinary),
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    protected function findCardByToken(string $token): LoyaltyCard
    {
        $card = LoyaltyCard::withoutGlobalScope(ShopIsolationScope::class)
            ->with([
                'customer' => fn ($query) => $query->withTrashed(),
                'shop' => fn ($query) => $query->withTrashed(),
                'campaign' => fn ($query) => $query->withoutGlobalScopes(),
            ])
            ->where('token', $token)
            ->firstOrFail();

        abort_if(! $card->shop || $card->shop->trashed(), 404);

        // Auto-heal soft-deleted customer if an active card is opened (e.g. re-joined before restore fix)
        if ($card->customer && $card->customer->trashed()) {
            $card->customer->restore();
        }

        return $card;
    }
}
