<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\LoyaltyCard;
use App\Models\Scopes\ShopIsolationScope;
use App\Models\WalletRegistration;
use App\Services\WalletPassService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AppleWalletWebServiceController extends Controller
{
    /**
     * POST /api/apple-wallet/v1/devices/{deviceLibraryIdentifier}/registrations/{passTypeIdentifier}/{serialNumber}
     */
    public function register(Request $request, string $deviceLibraryIdentifier, string $passTypeIdentifier, string $serialNumber)
    {
        $card = $this->authorizePass($request, $serialNumber);
        if (!$card) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $pushToken = (string) ($request->input('pushToken') ?: $request->json('pushToken') ?: '');
        if ($pushToken === '') {
            return response()->json(['error' => 'Missing pushToken'], 400);
        }

        $registration = WalletRegistration::updateOrCreate(
            [
                'device_library_identifier' => $deviceLibraryIdentifier,
                'serial_number' => $serialNumber,
            ],
            [
                'loyalty_card_id' => $card->id,
                'pass_type_identifier' => $passTypeIdentifier,
                'push_token' => $pushToken,
            ]
        );

        return response()->noContent($registration->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * DELETE /api/apple-wallet/v1/devices/{deviceLibraryIdentifier}/registrations/{passTypeIdentifier}/{serialNumber}
     */
    public function unregister(Request $request, string $deviceLibraryIdentifier, string $passTypeIdentifier, string $serialNumber)
    {
        $rawAuth = $this->extractRawAuthHeader($request);
        if ($rawAuth !== '') {
            if (!str_starts_with($rawAuth, 'ApplePass ')) {
                return response()->json(['error' => 'Unauthorized'], 401);
            }
            $token = trim(substr($rawAuth, strlen('ApplePass ')));
            if ($token === '' || !hash_equals($serialNumber, $token)) {
                return response()->json(['error' => 'Unauthorized'], 401);
            }
        }

        // Clean up registration and return 200 even if the underlying LoyaltyCard was already hard-deleted from DB
        WalletRegistration::where('device_library_identifier', $deviceLibraryIdentifier)
            ->where('pass_type_identifier', $passTypeIdentifier)
            ->where('serial_number', $serialNumber)
            ->delete();

        return response()->noContent(200);
    }

    /**
     * GET /api/apple-wallet/v1/devices/{deviceLibraryIdentifier}/registrations/{passTypeIdentifier}
     */
    public function listUpdates(Request $request, string $deviceLibraryIdentifier, string $passTypeIdentifier)
    {
        $registrations = WalletRegistration::with([
            'loyaltyCard' => fn ($q) => $q->withoutGlobalScopes()->with(['shop', 'campaign']),
        ])
            ->where('device_library_identifier', $deviceLibraryIdentifier)
            ->where('pass_type_identifier', $passTypeIdentifier)
            ->get();

        if ($registrations->isEmpty()) {
            return response()->noContent(204);
        }

        $sinceRaw = $request->query('passesUpdatedSince');
        $sinceTs = ($sinceRaw !== null && $sinceRaw !== '') ? (int) $sinceRaw : null;

        $serialNumbers = [];
        $latestTimestamp = 0;

        foreach ($registrations as $reg) {
            $card = $reg->loyaltyCard;
            if (!$card) {
                continue;
            }

            $ts = $this->resolveEffectiveTimestamp($card);
            if ($ts > $latestTimestamp) {
                $latestTimestamp = $ts;
            }

            if ($sinceTs === null || $ts > $sinceTs) {
                $serialNumbers[] = $card->token;
            }
        }

        if (empty($serialNumbers)) {
            return response()->noContent(204);
        }

        return response()->json([
            'lastUpdated' => (string) $latestTimestamp,
            'serialNumbers' => array_values(array_unique($serialNumbers)),
        ]);
    }

    /**
     * GET /api/apple-wallet/v1/passes/{passTypeIdentifier}/{serialNumber}
     */
    public function latestPass(Request $request, string $passTypeIdentifier, string $serialNumber, WalletPassService $walletService)
    {
        $card = $this->authorizePass($request, $serialNumber);
        if (!$card) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $card->load([
            'customer',
            'shop',
            'campaign' => fn ($q) => $q->withoutGlobalScopes(),
        ]);

        $qrUrl = route('loyalty-card.show', $card->token);
        $rawLastModifiedTs = $this->resolveEffectiveTimestamp($card);

        // Compute deterministic content fingerprint of pass.json + visual assets so we NEVER return 200 with unchanged pass data
        $contentHash = sha1(json_encode([
            'payload' => $walletService->buildApplePassPayload($card, $qrUrl),
            'logo' => $card->shop?->logo,
            'bg' => $card->shop?->resolvedCardBgColor(),
            'accent' => $card->shop?->resolvedCardAccentColor(),
            'stamps' => $card->current_stamps_count,
            'status' => $card->reward_status,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $cacheKey = "apple_wallet_pass_state_{$card->id}";
        $cachedState = Cache::get($cacheKey);
        $contentUnchanged = is_array($cachedState) && ($cachedState['hash'] ?? null) === $contentHash;

        // If pass contents are byte-for-byte identical to the last served pass, keep the previous Last-Modified timestamp
        $effectiveTs = $contentUnchanged
            ? (int) ($cachedState['ts'] ?? $rawLastModifiedTs)
            : max($rawLastModifiedTs, is_array($cachedState) ? ((int) ($cachedState['ts'] ?? 0) + 1) : $rawLastModifiedTs);

        $lastModifiedHeader = gmdate('D, d M Y H:i:s', $effectiveTs) . ' GMT';

        // Honor If-Modified-Since per Apple PassKit Web Service spec (including Apache/LiteSpeed fallback)
        $ifModifiedSince = (string) (
            $request->header('If-Modified-Since')
            ?: $request->server('HTTP_IF_MODIFIED_SINCE')
            ?: $request->server('REDIRECT_HTTP_IF_MODIFIED_SINCE')
            ?: ($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? $_SERVER['REDIRECT_HTTP_IF_MODIFIED_SINCE'] ?? '')
        );

        if ($ifModifiedSince === '' && function_exists('apache_request_headers')) {
            $apacheHeaders = array_change_key_case((array) apache_request_headers(), CASE_LOWER);
            $ifModifiedSince = (string) ($apacheHeaders['if-modified-since'] ?? '');
        }

        if ($ifModifiedSince !== '') {
            try {
                $sinceTs = Carbon::parse($ifModifiedSince)->getTimestamp();
                if ($contentUnchanged || $effectiveTs <= $sinceTs) {
                    return response('', 304, [
                        'Last-Modified' => $lastModifiedHeader,
                    ]);
                }
            } catch (\Throwable $e) {
                // Ignore malformed If-Modified-Since header and serve fresh 200 pass
            }
        }

        Cache::put($cacheKey, ['hash' => $contentHash, 'ts' => $effectiveTs], now()->addDays(30));

        $pkpassBinary = $walletService->generateApplePkpass($card, $qrUrl);

        return response($pkpassBinary, 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Last-Modified' => $lastModifiedHeader,
            'Content-Length' => strlen($pkpassBinary),
        ]);
    }

    /**
     * POST /api/apple-wallet/v1/log
     */
    public function logErrors(Request $request)
    {
        Log::info('Apple Wallet device log', ['logs' => $request->input('logs', [])]);

        return response()->noContent(200);
    }

    protected function resolveEffectiveTimestamp(LoyaltyCard $card): int
    {
        $timestamps = [
            $card->updated_at?->getTimestamp() ?? 0,
            $card->wallet_message_updated_at?->getTimestamp() ?? 0,
            $card->shop?->updated_at?->getTimestamp() ?? 0,
            $card->campaign?->updated_at?->getTimestamp() ?? 0,
        ];

        $branchUpdated = Branch::withoutGlobalScope(ShopIsolationScope::class)
            ->where('shop_id', $card->shop_id)
            ->max('updated_at');

        if ($branchUpdated) {
            $timestamps[] = Carbon::parse($branchUpdated)->getTimestamp();
        }

        $maxTs = max($timestamps);

        return $maxTs > 0 ? $maxTs : now()->getTimestamp();
    }

    protected function extractRawAuthHeader(Request $request): string
    {
        $authHeader = (string) (
            $request->header('Authorization')
            ?: $request->server('HTTP_AUTHORIZATION')
            ?: $request->server('REDIRECT_HTTP_AUTHORIZATION')
            ?: ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '')
        );

        if ($authHeader === '' && function_exists('apache_request_headers')) {
            $apacheHeaders = array_change_key_case((array) apache_request_headers(), CASE_LOWER);
            $authHeader = (string) ($apacheHeaders['authorization'] ?? '');
        }

        return $authHeader;
    }

    protected function authorizePass(Request $request, string $serialNumber): ?LoyaltyCard
    {
        $authHeader = $this->extractRawAuthHeader($request);

        if (!str_starts_with($authHeader, 'ApplePass ')) {
            return null;
        }

        $token = trim(substr($authHeader, strlen('ApplePass ')));
        if ($token === '' || !hash_equals($serialNumber, $token)) {
            return null;
        }

        return LoyaltyCard::withoutGlobalScopes()->where('token', $serialNumber)->first();
    }
}
