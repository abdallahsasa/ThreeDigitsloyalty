<?php

namespace Tests\Feature;

use App\Mail\CustomerWelcomeMail;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\LoyaltyCampaign;
use App\Models\LoyaltyCard;
use App\Models\Plan;
use App\Models\Shop;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoyaltyPlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_public_loyalty_card_page_renders_and_returns_404_for_unknown_token(): void
    {
        $plan = Plan::create(['name' => 'Starter', 'price' => 29, 'status' => 'active']);
        $shop = Shop::create(['name' => 'Beanery', 'plan_id' => $plan->id, 'status' => 'active']);
        $customer = Customer::create(['name' => 'Omar', 'phone' => '+966511111111', 'status' => 'active']);
        $campaign = LoyaltyCampaign::create([
            'shop_id' => $shop->id,
            'name' => 'Coffee Club',
            'required_purchases_count' => 5,
            'reward_name' => 'Free Espresso',
            'status' => 'active',
        ]);
        $card = LoyaltyCard::create([
            'customer_id' => $customer->id,
            'shop_id' => $shop->id,
            'campaign_id' => $campaign->id,
            'token' => Str::random(32),
            'current_stamps_count' => 2,
            'reward_status' => 'not_ready',
        ]);

        $this->get(route('loyalty-card.show', $card->token))
            ->assertStatus(200)
            ->assertSee('Beanery')
            ->assertSee('Omar')
            ->assertSee('Free Espresso');

        $this->get(route('loyalty-card.show', 'non-existent-token'))
            ->assertStatus(404);

        $this->get(route('loyalty-card.manifest', $card->token))
            ->assertStatus(200)
            ->assertJsonPath('display', 'standalone');

        $this->get(route('loyalty-card.apple-payload', $card->token))
            ->assertStatus(200)
            ->assertJsonPath('serialNumber', $card->token);

        $pkpassResponse = $this->get(route('loyalty-card.apple-pass', $card->token))
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/vnd.apple.pkpass');

        $tmpZip = tempnam(sys_get_temp_dir(), 'pkpass_test_');
        file_put_contents($tmpZip, $pkpassResponse->getContent());
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmpZip) === true);
        foreach (['pass.json', 'manifest.json', 'signature', 'icon.png', 'icon@2x.png', 'icon@3x.png', 'logo.png', 'logo@2x.png', 'logo@3x.png', 'strip.png', 'strip@2x.png', 'strip@3x.png'] as $entry) {
            $this->assertNotFalse($zip->locateName($entry), "Missing {$entry} in .pkpass archive");
        }
        $this->assertNotEmpty($zip->getFromName('signature'));
        $zip->close();
        @unlink($tmpZip);

        $googleResponse = $this->get(route('loyalty-card.google-pass', $card->token))
            ->assertStatus(302);
        $redirectLocation = $googleResponse->headers->get('Location');
        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $redirectLocation);
        $jwt = substr($redirectLocation, strlen('https://pay.google.com/gp/v/save/'));
        $this->assertCount(3, explode('.', $jwt));
    }

    public function test_language_switcher_updates_session_locale(): void
    {
        $this->get(route('lang.switch', 'ar'))
            ->assertRedirect()
            ->assertSessionHas('locale', 'ar');
    }

    public function test_shop_isolation_scope_prevents_cross_tenant_data_access(): void
    {
        $shopA = Shop::create(['name' => 'Shop A', 'status' => 'active']);
        $shopB = Shop::create(['name' => 'Shop B', 'status' => 'active']);

        LoyaltyCampaign::create([
            'shop_id' => $shopA->id,
            'name' => 'Campaign A',
            'required_purchases_count' => 5,
            'reward_name' => 'Reward A',
            'status' => 'active',
        ]);

        LoyaltyCampaign::create([
            'shop_id' => $shopB->id,
            'name' => 'Campaign B',
            'required_purchases_count' => 5,
            'reward_name' => 'Reward B',
            'status' => 'active',
        ]);

        $ownerA = User::factory()->create(['shop_id' => $shopA->id]);
        $ownerA->assignRole('Shop Owner');

        $this->actingAs($ownerA);
        $visibleToA = LoyaltyCampaign::pluck('name')->all();

        $this->assertSame(['Campaign A'], $visibleToA);
    }

    public function test_mobile_api_login_stamp_and_redeem_flow(): void
    {
        $shop = Shop::create(['name' => 'API Cafe', 'status' => 'active']);
        $cashier = User::factory()->create([
            'email' => 'cashier@apicafe.test',
            'password' => 'secret123',
            'shop_id' => $shop->id,
        ]);
        $cashier->assignRole('Cashier');

        $customer = Customer::create(['name' => 'Lina', 'phone' => '+966522222222', 'status' => 'active']);
        $campaign = LoyaltyCampaign::create([
            'shop_id' => $shop->id,
            'name' => '2-Stamp Promo',
            'required_purchases_count' => 2,
            'reward_name' => 'Free Cookie',
            'status' => 'active',
        ]);
        $card = LoyaltyCard::create([
            'customer_id' => $customer->id,
            'shop_id' => $shop->id,
            'campaign_id' => $campaign->id,
            'token' => Str::random(32),
            'current_stamps_count' => 0,
            'reward_status' => 'not_ready',
        ]);

        $loginResponse = $this->postJson('/api/login', [
            'email' => 'cashier@apicafe.test',
            'password' => 'secret123',
        ])->assertStatus(200);

        $bearer = $loginResponse->json('token');
        $this->assertNotEmpty($bearer);

        $this->withToken($bearer)
            ->postJson("/api/cards/{$card->token}/stamp")
            ->assertStatus(200)
            ->assertJsonPath('data.current_stamps_count', 1);

        $this->withToken($bearer)
            ->postJson("/api/cards/{$card->token}/stamp")
            ->assertStatus(200)
            ->assertJsonPath('data.reward_status', 'ready');

        $this->withToken($bearer)
            ->postJson("/api/cards/{$card->token}/redeem")
            ->assertStatus(200)
            ->assertJsonPath('data.current_stamps_count', 0)
            ->assertJsonPath('data.reward_status', 'not_ready');
    }

    public function test_shop_qr_scanner_page_renders_without_schema_type_error(): void
    {
        $shop = Shop::create(['name' => 'Scanner Cafe', 'status' => 'active']);
        $owner = User::factory()->create(['shop_id' => $shop->id]);
        $owner->assignRole('Shop Owner');

        $this->actingAs($owner)
            ->get("/shop/{$shop->id}/q-r-scanner")
            ->assertStatus(200)
            ->assertSee('البحث عن بطاقة العميل');

        $this->actingAs($owner)
            ->get("/shop/{$shop->id}/shop-qr-code")
            ->assertStatus(200)
            ->assertSee('كيف يعمل رمز QR لعملائك؟');
    }

    public function test_customer_can_join_shop_via_qr_landing_and_receives_arabic_cairo_welcome_email(): void
    {
        Mail::fake();

        $shop = Shop::create(['name' => 'Roast & Co Coffee', 'status' => 'active']);
        $campaign = LoyaltyCampaign::create([
            'shop_id' => $shop->id,
            'name' => 'VIP Stamp Card',
            'required_purchases_count' => 8,
            'reward_name' => 'Free Signature Latte',
            'status' => 'active',
        ]);

        $this->assertSame('roast-co-coffee', $shop->slug);

        $this->get("/join/{$shop->id}")
            ->assertStatus(301)
            ->assertRedirect(route('shop.join', $shop->slug));

        $this->get(route('shop.join', $shop->slug))
            ->assertStatus(200)
            ->assertSee('Roast & Co Coffee')
            ->assertSee('Free Signature Latte');

        $this->get(route('shop.join.poster', $shop->slug))
            ->assertStatus(200)
            ->assertSee('Roast & Co Coffee')
            ->assertSee('Free Signature Latte');

        $response = $this->post(route('shop.join.store', $shop->slug), [
            'name' => 'Fahad Al-Saud',
            'email' => 'fahad@example.test',
            'phone' => '+966559998877',
        ]);

        $customer = Customer::where('phone', '+966559998877')->firstOrFail();
        $card = LoyaltyCard::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('shop_id', $shop->id)
            ->firstOrFail();

        $response->assertRedirect(route('loyalty-card.show', ['token' => $card->token, 'joined' => 1]));

        Mail::assertSent(CustomerWelcomeMail::class, function (CustomerWelcomeMail $mail) use ($customer, $shop) {
            $html = $mail->render();

            return $mail->hasTo($customer->email)
                && str_contains($html, 'Cairo')
                && str_contains($html, 'ThreeDigits Loyalty')
                && str_contains($html, e($shop->name))
                && str_contains($html, e($customer->name));
        });
    }

    public function test_branch_creation_persists_manager_and_status_and_shop_logo_url_resolves_uploads(): void
    {
        $shop = Shop::create([
            'name' => 'Emerald Roasters',
            'logo' => 'shops/shop-emerald.png',
            'status' => 'active',
        ]);

        $this->assertStringEndsWith('/uploads/shops/shop-emerald.png', $shop->logo_url);

        $manager = User::factory()->create(['shop_id' => $shop->id]);
        $manager->assignRole('Branch Manager');

        $branch = Branch::create([
            'shop_id' => $shop->id,
            'name' => 'Olaya Branch',
            'address' => 'Olaya St, Riyadh',
            'phone' => '+966500001122',
            'manager_id' => $manager->id,
            'status' => 'inactive',
        ]);

        $this->assertSame($manager->id, $branch->fresh()->manager_id);
        $this->assertSame('inactive', $branch->fresh()->status);
        $this->assertTrue($branch->manager->is($manager));
    }

    public function test_admin_and_shop_filament_resources_render_successfully_in_arabic(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('Super Admin');

        $shop = Shop::create(['name' => 'QA Test Shop', 'status' => 'active']);
        $owner = User::factory()->create(['shop_id' => $shop->id]);
        $owner->assignRole('Shop Owner');

        foreach (['/admin', '/admin/plans', '/admin/shops', '/admin/subscriptions', '/admin/users'] as $adminUrl) {
            $this->actingAs($superAdmin)->get($adminUrl)->assertStatus(200);
        }

        foreach ([
            "/shop/{$shop->id}",
            "/shop/{$shop->id}/getting-started",
            "/shop/{$shop->id}/wallet-notifications",
            "/shop/{$shop->id}/branches",
            "/shop/{$shop->id}/customers",
            "/shop/{$shop->id}/loyalty-campaigns",
            "/shop/{$shop->id}/loyalty-cards",
            "/shop/{$shop->id}/loyalty-transactions",
            "/shop/{$shop->id}/users",
        ] as $shopUrl) {
            $this->actingAs($owner)->get($shopUrl)->assertStatus(200);
        }
    }

    public function test_homepage_and_merchant_self_registration_and_funnel_tracking(): void
    {
        $starter = Plan::create(['name' => 'Starter', 'price' => 9, 'features' => ['1 Branch'], 'status' => 'active']);
        $business = Plan::create(['name' => 'Business', 'price' => 19, 'features' => ['Up to 5 Branches'], 'status' => 'active']);

        // Homepage in Arabic (default) & English: no /admin link, no Luxury SaaS copy, no crossed-out pricing
        $this->get('/')
            ->assertStatus(200)
            ->assertDontSee('href="' . url('/admin') . '"', false)
            ->assertDontSee('Luxury Digital Loyalty')
            ->assertDontSee('line-through')
            ->assertSee('بطاقات أختام رقمية يفتحها عملاؤك في المتصفح.')
            ->assertSee('بيانات توضيحية')
            ->assertSee('Apple Wallet')
            ->assertSee('Google Wallet')
            ->assertSee('مقهى الياسمين')
            ->assertSee('31 ديسمبر 2026');

        $this->get('/ar')
            ->assertStatus(200)
            ->assertSee('lang="ar" dir="rtl"', false)
            ->assertSee('<link rel="canonical" href="' . route('home.ar') . '">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="' . route('home.en') . '">', false)
            ->assertSee('ابدأ مجاناً')
            ->assertSee(route('legal.privacy.ar'), false)
            ->assertSee(route('legal.terms.ar'), false)
            ->assertDontSee('pending publication');

        $this->get('/en')
            ->assertStatus(200)
            ->assertSee('lang="en" dir="ltr"', false)
            ->assertSee('<link rel="canonical" href="' . route('home.en') . '">', false)
            ->assertSee('<link rel="alternate" hreflang="ar" href="' . route('home.ar') . '">', false)
            ->assertSee('Digital stamp cards your customers open in their browser.')
            ->assertSee('Sample data')
            ->assertSee('Apple Wallet')
            ->assertSee('Google Wallet')
            ->assertSee('Start free')
            ->assertSee('Try the card')
            ->assertSee('Jasmine Café')
            ->assertSee('December 31, 2026')
            ->assertSee('A product by Three Digit Software')
            ->assertSee(route('legal.privacy.en'), false)
            ->assertSee(route('legal.terms.en'), false)
            ->assertDontSee('pending publication');

        // Legal pages in AR and EN
        foreach (['/ar/privacy', '/en/privacy', '/ar/terms', '/en/terms'] as $legalUrl) {
            $this->get($legalUrl)->assertStatus(200);
        }

        // Language switch from /register preserves selected plan
        $this->from(route('merchant.register', ['plan' => 'business']))
            ->get(route('lang.switch', ['locale' => 'ar', 'plan' => 'business']))
            ->assertRedirect(route('merchant.register', ['plan' => 'business']));

        $this->get(route('merchant.register', ['plan' => 'business']))
            ->assertStatus(200)
            ->assertSee('أنشئ حساب متجري')
            ->assertSee(route('legal.privacy.ar'), false)
            ->assertSee(route('legal.terms.ar'), false);

        $this->get(route('lang.switch', 'en'));
        $this->get(route('merchant.register', ['plan' => 'business']))
            ->assertStatus(200)
            ->assertSee('Create my store account')
            ->assertSee(route('legal.privacy.en'), false)
            ->assertSee(route('legal.terms.en'), false);

        // Customer can join a shop with country code (+963 Syria default) + local digits (email optional)
        $phoneOnlyShop = Shop::create(['name' => 'No Email Cafe', 'status' => 'active']);
        $this->get(route('shop.join', $phoneOnlyShop->slug))
            ->assertStatus(200)
            ->assertSee('value="+963" selected', false)
            ->assertSee(route('legal.privacy.en'), false)
            ->assertSee(route('legal.terms.en'), false);

        $this->post(route('shop.join.store', $phoneOnlyShop->slug), [
            'name' => 'Invalid Phone User',
            'country_code' => '+963',
            'phone' => 'not-a-phone',
        ])->assertSessionHasErrors('phone');

        $this->post(route('shop.join.store', $phoneOnlyShop->slug), [
            'name' => 'Salma Hassan',
            'country_code' => '+963',
            'phone' => '0944112233',
        ])->assertRedirect();
        $this->assertDatabaseHas('customers', ['phone' => '+963944112233', 'email' => null]);

        // Funnel tracking endpoint
        $this->postJson(route('funnel.track'), [
            'event' => 'demo_completed',
            'properties' => ['email' => 'should-be-stripped@test.com'],
        ])->assertStatus(204);

        // Merchant registration retains selected plan and creates Shop + Subscription + Owner
        $this->get(route('merchant.register', ['plan' => 'business']))
            ->assertStatus(200)
            ->assertSee('Business');

        $response = $this->post(route('merchant.register.store'), [
            'shop_name' => 'Cedar Espresso Bar',
            'name' => 'Tariq Mansour',
            'email' => 'tariq@cedarespresso.test',
            'password' => 'StrongPass123!',
            'plan' => 'business',
        ]);

        $shop = Shop::where('slug', 'cedar-espresso-bar')->firstOrFail();
        $user = User::where('email', 'tariq@cedarespresso.test')->firstOrFail();

        $this->assertSame($business->id, $shop->plan_id);
        $this->assertSame($shop->id, $user->shop_id);
        $this->assertTrue($user->hasRole('Shop Owner'));
        $this->assertDatabaseHas('subscriptions', [
            'shop_id' => $shop->id,
            'plan_id' => $business->id,
            'ends_at' => '2026-12-31',
            'status' => 'active',
        ]);

        $response->assertRedirect("/shop/{$shop->id}/getting-started");
        $this->actingAs($user)->get("/shop/{$shop->id}/getting-started")->assertStatus(200);
    }

    public function test_apple_wallet_web_service_registers_lists_and_serves_updated_passes(): void
    {
        $shop = Shop::create(['name' => 'Push Cafe', 'status' => 'active']);
        $customer = Customer::create(['name' => 'Zaid Ali', 'phone' => '+963944556677', 'status' => 'active']);
        $campaign = LoyaltyCampaign::create([
            'shop_id' => $shop->id,
            'name' => 'Push Stamps',
            'required_purchases_count' => 6,
            'reward_name' => 'Free Latte',
            'status' => 'active',
        ]);
        $card = LoyaltyCard::create([
            'customer_id' => $customer->id,
            'shop_id' => $shop->id,
            'campaign_id' => $campaign->id,
            'token' => Str::random(32),
            'current_stamps_count' => 3,
            'reward_status' => 'not_ready',
        ]);

        $passType = config('services.wallet.apple_pass_type_id', 'pass.com.threedigitsoftware.loyalty');
        $deviceId = 'device-lib-12345';

        // Unauthorized without ApplePass token
        $this->postJson("/api/apple-wallet/v1/devices/{$deviceId}/registrations/{$passType}/{$card->token}", [
            'pushToken' => 'apns-token-abc',
        ])->assertStatus(401);

        // Register device pushToken
        $this->withHeaders(['Authorization' => "ApplePass {$card->token}"])
            ->postJson("/api/apple-wallet/v1/devices/{$deviceId}/registrations/{$passType}/{$card->token}", [
                'pushToken' => 'apns-token-abc',
            ])->assertStatus(201);

        $this->assertDatabaseHas('wallet_registrations', [
            'loyalty_card_id' => $card->id,
            'device_library_identifier' => $deviceId,
            'push_token' => 'apns-token-abc',
        ]);

        // List updated serialNumbers
        $this->getJson("/api/apple-wallet/v1/devices/{$deviceId}/registrations/{$passType}")
            ->assertStatus(200)
            ->assertJsonPath('serialNumbers.0', $card->token);

        // Fetch updated .pkpass
        $this->withHeaders(['Authorization' => "ApplePass {$card->token}"])
            ->get("/api/apple-wallet/v1/passes/{$passType}/{$card->token}")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/vnd.apple.pkpass');

        // Unregister device
        $this->withHeaders(['Authorization' => "ApplePass {$card->token}"])
            ->deleteJson("/api/apple-wallet/v1/devices/{$deviceId}/registrations/{$passType}/{$card->token}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('wallet_registrations', [
            'loyalty_card_id' => $card->id,
            'device_library_identifier' => $deviceId,
        ]);
    }

    public function test_landing_pages_render_canonical_hreflang_and_localized_ctas(): void
    {
        Plan::create(['name' => 'Starter', 'price' => 19, 'status' => 'active', 'features' => ['1 Branch']]);

        $arResponse = $this->get(route('home.ar'))
            ->assertStatus(200)
            ->assertSee('<link rel="canonical" href="' . route('home.ar') . '">', false)
            ->assertSee('<link rel="alternate" hreflang="ar" href="' . route('home.ar') . '">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="' . route('home.en') . '">', false)
            ->assertSee('جرّب البطاقة')
            ->assertSee('ابدأ مجاناً مع البداية')
            ->assertSee('31 ديسمبر 2026')
            ->assertDontSee('31 كانون الأول 2026')
            ->assertSee('images/landing/hero-checkout.webp', false)
            ->assertSee('images/landing/hero-checkout-mobile.webp', false)
            ->assertSee('images/landing/step-1-scan.webp', false)
            ->assertSee('images/landing/step-2-card.webp', false)
            ->assertSee('images/landing/step-3-stamp.webp', false)
            ->assertSee('images/landing/ui-qr-poster.webp', false)
            ->assertSee('images/landing/ui-customer-join.webp', false)
            ->assertSee('images/landing/collage-growth-ar.webp', false)
            ->assertSee('images/landing/collage-engagement-ar.webp', false)
            ->assertSee('images/landing/collage-stamper-ar.webp', false)
            ->assertSee('images/landing/industry-cafe.webp', false)
            ->assertSee('images/landing/industry-restaurant.webp', false)
            ->assertSee('images/landing/industry-salon.webp', false);

        $this->assertSame(200, $arResponse->getStatusCode());

        $this->get(route('home.en'))
            ->assertStatus(200)
            ->assertSee('<link rel="canonical" href="' . route('home.en') . '">', false)
            ->assertSee('<link rel="alternate" hreflang="ar" href="' . route('home.ar') . '">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="' . route('home.en') . '">', false)
            ->assertSee('Try the card')
            ->assertSee('images/landing/collage-growth-en.webp', false)
            ->assertSee('images/landing/collage-engagement-en.webp', false)
            ->assertSee('images/landing/collage-stamper-en.webp', false)
            ->assertSee('Start free with Starter');
    }

    public function test_merchant_register_validation_is_localized_and_accessible(): void
    {
        Plan::create(['name' => 'Starter', 'price' => 19, 'status' => 'active']);

        $arRes = $this->withSession(['locale' => 'ar'])
            ->followingRedirects()
            ->from(route('merchant.register', ['plan' => 'starter']))
            ->post(route('merchant.register.store'), [
                'shop_name' => '',
                'name' => '',
                'email' => 'not-an-email',
                'password' => '123',
                'plan' => 'starter',
            ]);

        $arRes->assertStatus(200)
            ->assertSee('يرجى إدخال اسم المتجر.')
            ->assertSee('يرجى إدخال اسمك الكامل.')
            ->assertSee('يرجى إدخال بريد إلكتروني صحيح.')
            ->assertSee('يجب أن تتكون كلمة المرور من 8 أحرف على الأقل.')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="shop_name-error"', false);

        $enRes = $this->withSession(['locale' => 'en'])
            ->followingRedirects()
            ->from(route('merchant.register', ['plan' => 'starter']))
            ->post(route('merchant.register.store'), [
                'shop_name' => '',
                'name' => '',
                'email' => '',
                'password' => '',
                'plan' => 'starter',
            ]);

        $enRes->assertStatus(200)
            ->assertSee('Please enter your store name.')
            ->assertSee('Please enter your full name.')
            ->assertSee('Please enter your email address.')
            ->assertSee('Please enter a password.');
    }

    public function test_shop_login_uses_start_free_cta_and_language_switch(): void
    {
        $this->get('/shop/login?lang=ar')
            ->assertStatus(200)
            ->assertSee('ابدأ مجاناً')
            ->assertDontSee('أنشئ بطاقة متجرك')
            ->assertSee('lang=en', false);

        $this->get('/shop/login?lang=en')
            ->assertStatus(200)
            ->assertSee('Start free')
            ->assertDontSee('Create your store’s card')
            ->assertSee('lang=ar', false);
    }

    public function test_apple_pass_payload_includes_branch_geolocation_and_relevant_text(): void
    {
        $shop = Shop::create(['name' => 'Geo Cafe', 'status' => 'active', 'default_language' => 'en']);
        Branch::create([
            'shop_id' => $shop->id,
            'name' => 'Main Branch',
            'latitude' => 33.5138000,
            'longitude' => 36.2765000,
            'nearby_message' => 'Stop by Geo Cafe for your next stamp!',
            'status' => 'active',
        ]);
        $customer = Customer::create(['name' => 'Lina', 'phone' => '+963933112233', 'status' => 'active']);
        $campaign = LoyaltyCampaign::create([
            'shop_id' => $shop->id,
            'name' => 'Geo Club',
            'required_purchases_count' => 6,
            'reward_name' => 'Free Latte',
            'status' => 'active',
        ]);
        $card = LoyaltyCard::create([
            'customer_id' => $customer->id,
            'shop_id' => $shop->id,
            'campaign_id' => $campaign->id,
            'token' => Str::random(32),
            'current_stamps_count' => 2,
            'reward_status' => 'not_ready',
        ]);

        $this->getJson(route('loyalty-card.apple-payload', $card->token))
            ->assertStatus(200)
            ->assertJsonPath('maxDistance', 100)
            ->assertJsonPath('locations.0.latitude', 33.5138)
            ->assertJsonPath('locations.0.longitude', 36.2765)
            ->assertJsonPath('locations.0.relevantText', 'Stop by Geo Cafe for your next stamp!')
            ->assertJsonPath('storeCard.auxiliaryFields.0.key', 'latest_message')
            ->assertJsonPath('storeCard.auxiliaryFields.0.changeMessage', '%@');
    }

    public function test_shop_custom_card_colors_and_dual_logos_render_on_card_and_wallet_payload(): void
    {
        $shop = Shop::create([
            'name' => 'Velvet Espresso',
            'status' => 'active',
            'logo' => 'shops/velvet-logo.png',
            'card_bg_color' => '#065F46',
            'card_accent_color' => '#10B981',
            'card_text_color' => '#FFFFFF',
        ]);
        $owner = User::create([
            'name' => 'Velvet Owner',
            'email' => 'owner@velvet.test',
            'password' => bcrypt('password123'),
            'shop_id' => $shop->id,
        ]);
        $owner->assignRole('Shop Owner');

        $customer = Customer::create(['name' => 'Maya', 'phone' => '+963944000111', 'status' => 'active']);
        $campaign = LoyaltyCampaign::create([
            'shop_id' => $shop->id,
            'name' => 'Espresso Club',
            'required_purchases_count' => 6,
            'reward_name' => 'Free Cortado',
            'status' => 'active',
        ]);
        $card = LoyaltyCard::create([
            'customer_id' => $customer->id,
            'shop_id' => $shop->id,
            'campaign_id' => $campaign->id,
            'token' => Str::random(32),
            'current_stamps_count' => 3,
            'reward_status' => 'not_ready',
        ]);

        // Shop Owner can access Card Design & Logo dashboard page
        $this->actingAs($owner)
            ->get("/shop/{$shop->id}/card-branding")
            ->assertStatus(200)
            ->assertSee('Velvet Espresso');

        // Customer web loyalty card applies chosen colors + displays both ThreeDigits logo and Shop logo
        $this->get(route('loyalty-card.show', $card->token))
            ->assertStatus(200)
            ->assertSee('#065F46')
            ->assertSee('#10B981')
            ->assertSee('images/logo-icon.png', false)
            ->assertSee('uploads/shops/velvet-logo.png', false);

        // QR join page live preview also applies custom colors and dual logos
        $this->get(route('shop.join', $shop->slug))
            ->assertStatus(200)
            ->assertSee('#065F46')
            ->assertSee('images/logo-icon.png', false)
            ->assertSee('uploads/shops/velvet-logo.png', false);

        // Printable QR poster (/join/{shop}/poster?print=1) & Shop Dashboard QR page show custom colors + both logos + category icon
        $this->get(route('shop.join.poster', ['shop' => $shop->slug, 'print' => 1]))
            ->assertStatus(200)
            ->assertSee('#065F46')
            ->assertSee('#10B981')
            ->assertSee('data-category-icon="cafe"', false)
            ->assertSee('data-category-medallion="cafe"', false)
            ->assertSee('Apple Wallet')
            ->assertSee('Google Wallet')
            ->assertSee('Powered by ThreeDigits Loyalty')
            ->assertSee('images/logo-icon.png', false)
            ->assertSee('uploads/shops/velvet-logo.png', false);

        // Classic minimal cream variant also renders category icon + logos + custom colors
        $this->get(route('shop.join.poster', ['shop' => $shop->slug, 'style' => 'minimal']))
            ->assertStatus(200)
            ->assertSee('#065F46')
            ->assertSee('data-category-icon="cafe"', false)
            ->assertSee('uploads/shops/velvet-logo.png', false);

        // Changing shop category dynamically swaps the poster icon & medallion
        $shop->update(['category' => 'salon']);
        $this->get(route('shop.join.poster', $shop->slug))
            ->assertStatus(200)
            ->assertSee('SALON & SPA')
            ->assertSee('data-category-icon="salon"', false)
            ->assertSee('data-category-medallion="salon"', false);

        $this->actingAs($owner)
            ->get("/shop/{$shop->id}/shop-qr-code")
            ->assertStatus(200)
            ->assertSee('#065F46')
            ->assertSee('data-category-icon="salon"', false)
            ->assertSee('images/logo-icon.png', false)
            ->assertSee('uploads/shops/velvet-logo.png', false);

        // Apple Wallet payload uses the custom RGB background & foreground colors
        $this->getJson(route('loyalty-card.apple-payload', $card->token))
            ->assertStatus(200)
            ->assertJsonPath('backgroundColor', 'rgb(6, 95, 70)')
            ->assertJsonPath('foregroundColor', 'rgb(255, 255, 255)');
    }

    public function test_soft_deleted_customer_rejoining_shop_restores_customer_and_renders_card_without_null_error(): void
    {
        Mail::fake();

        $shop = Shop::create(['name' => 'Roast & Co Coffee', 'status' => 'active']);
        $campaign = LoyaltyCampaign::create([
            'shop_id' => $shop->id,
            'name' => 'VIP Stamp Card',
            'required_purchases_count' => 8,
            'reward_name' => 'Free Signature Latte',
            'status' => 'active',
        ]);

        // Customer previously existed and was soft-deleted
        $customer = Customer::create([
            'name' => 'Old Name',
            'phone' => '+966550001122',
            'status' => 'active',
        ]);
        $existingCard = LoyaltyCard::create([
            'customer_id' => $customer->id,
            'shop_id' => $shop->id,
            'campaign_id' => $campaign->id,
            'token' => 'LOQGj9SRFyw5jw6ZDDqyWC6ZVzQ2sit9',
            'current_stamps_count' => 2,
            'reward_status' => 'not_ready',
        ]);
        $customer->delete();
        $this->assertSoftDeleted('customers', ['id' => $customer->id]);

        // Even before re-joining, visiting an existing card whose customer was soft-deleted auto-heals & renders 200
        $this->get(route('loyalty-card.show', ['token' => $existingCard->token, 'joined' => 1]))
            ->assertStatus(200)
            ->assertSee('Old Name');

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'deleted_at' => null]);

        // Soft-delete both customer and card, then re-join via POST /join/{shop}:
        // must restore the customer (unique phone) and issue a BRAND-NEW card (0 stamps, new token),
        // NOT resurrect the deleted card with its old stamps/token.
        $customer->delete();
        $existingCard->delete();

        $response = $this->post(route('shop.join.store', $shop->slug), [
            'name' => 'Restored Customer',
            'email' => 'restored@example.test',
            'phone' => '+966550001122',
        ]);

        $newCard = LoyaltyCard::withoutGlobalScope(\App\Models\Scopes\ShopIsolationScope::class)
            ->where('customer_id', $customer->id)
            ->where('shop_id', $shop->id)
            ->firstOrFail();

        $this->assertNotSame($existingCard->id, $newCard->id);
        $this->assertNotSame($existingCard->token, $newCard->token);
        $this->assertSame(0, (int) $newCard->current_stamps_count);
        $this->assertSame('not_ready', $newCard->reward_status);
        $this->assertSoftDeleted('loyalty_cards', ['id' => $existingCard->id]);

        // Old deleted card URL must return 404
        $this->get(route('loyalty-card.show', ['token' => $existingCard->token]))
            ->assertStatus(404);

        $response->assertRedirect(route('loyalty-card.show', ['token' => $newCard->token, 'joined' => 1]));

        $this->get(route('loyalty-card.show', ['token' => $newCard->token, 'joined' => 1]))
            ->assertStatus(200)
            ->assertSee('Restored Customer')
            ->assertSee('+966550001122');

        // A shop without explicit custom colors (e.g. GreenLeaf Pharmacy) automatically gets its category palette & icon on /join/{shop}
        $pharmacy = Shop::create(['name' => 'GreenLeaf Pharmacy', 'status' => 'active']);
        $this->get(route('shop.join', $pharmacy->slug))
            ->assertStatus(200)
            ->assertSee('#064E3B')
            ->assertSee('#059669')
            ->assertSee('WELLNESS & CARE')
            ->assertSee('data-category-icon="wellness"', false);
    }

    public function test_getting_started_steps_auto_redirect_back_after_completion(): void
    {
        $shop = Shop::create(['name' => 'Onboarding Cafe', 'status' => 'active']);
        $owner = User::create([
            'name' => 'New Merchant',
            'email' => 'new@onboarding.test',
            'password' => bcrypt('password123'),
            'shop_id' => $shop->id,
        ]);
        $owner->assignRole('Shop Owner');

        $this->actingAs($owner);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('shop'));
        \Filament\Facades\Filament::setTenant($shop);

        // Getting Started renders onboarding=1 links directly to step forms
        $this->get("/shop/{$shop->id}/getting-started")
            ->assertStatus(200)
            ->assertSee("/shop/{$shop->id}/card-branding?onboarding=1", false)
            ->assertSee("/shop/{$shop->id}/loyalty-campaigns/create?onboarding=1", false)
            ->assertSee("/shop/{$shop->id}/shop-qr-code?onboarding=1", false)
            ->assertSee("/shop/{$shop->id}/q-r-scanner?onboarding=1", false);

        // Step 1: Saving CardBranding with onboarding=1 redirects back to Getting Started
        \Livewire\Livewire::withQueryParams(['onboarding' => '1'])
            ->test(\App\Filament\Shop\Pages\CardBranding::class)
            ->set('data.category', 'cafe')
            ->set('data.card_bg_color', '#2C1B18')
            ->set('data.card_accent_color', '#8E3B20')
            ->set('data.card_text_color', '#FFFFFF')
            ->call('save')
            ->assertRedirect(url("/shop/{$shop->id}/getting-started"));

        // Step 2: Creating first LoyaltyCampaign with onboarding=1 redirects back to Getting Started
        \Livewire\Livewire::withQueryParams(['onboarding' => '1'])
            ->test(\App\Filament\Shop\Resources\LoyaltyCampaigns\Pages\CreateLoyaltyCampaign::class)
            ->fillForm([
                'name' => 'Coffee Club',
                'type' => 'stamps',
                'required_purchases_count' => 6,
                'reward_name' => 'Free Flat White',
                'status' => 'active',
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(url("/shop/{$shop->id}/getting-started"));

        // Step 3: Visiting ShopQrCode with onboarding=1 marks QR reviewed
        $this->get("/shop/{$shop->id}/shop-qr-code?onboarding=1")
            ->assertStatus(200)
            ->assertSee("/shop/{$shop->id}/getting-started", false);

        // Step 4: Issuing first stamp in QRScanner with onboarding=1 redirects back to Getting Started
        $campaign = LoyaltyCampaign::withoutGlobalScopes()->where('shop_id', $shop->id)->firstOrFail();
        $customer = Customer::create(['name' => 'Test Member', 'phone' => '+963944123456', 'status' => 'active']);
        $card = LoyaltyCard::create([
            'customer_id' => $customer->id,
            'shop_id' => $shop->id,
            'campaign_id' => $campaign->id,
            'token' => Str::random(32),
            'current_stamps_count' => 0,
            'reward_status' => 'not_ready',
        ]);

        \Livewire\Livewire::withQueryParams(['onboarding' => '1'])
            ->test(\App\Filament\Shop\Pages\QRScanner::class)
            ->set('token', $card->token)
            ->call('searchCard')
            ->call('addPurchase')
            ->assertRedirect(url("/shop/{$shop->id}/getting-started"));
    }

    public function test_apple_wallet_web_service_accepts_apache_redirect_http_authorization_header(): void
    {
        $shop = Shop::create(['name' => 'Apache Auth Cafe', 'status' => 'active']);
        $campaign = LoyaltyCampaign::create([
            'shop_id' => $shop->id,
            'name' => 'VIP Pass',
            'required_purchases_count' => 6,
            'reward_name' => 'Free Coffee',
            'status' => 'active',
        ]);
        $customer = Customer::create(['name' => 'Sami', 'phone' => '+963933998877', 'status' => 'active']);
        $card = LoyaltyCard::create([
            'customer_id' => $customer->id,
            'shop_id' => $shop->id,
            'campaign_id' => $campaign->id,
            'token' => 'yHDQ2hHd1kmsNzCrZVbvAm7FrTsDZVmE',
            'current_stamps_count' => 1,
            'reward_status' => 'not_ready',
        ]);

        // Simulate cPanel/Apache internal rewrite moving Authorization into REDIRECT_HTTP_AUTHORIZATION
        $this->call(
            'POST',
            "/api/apple-wallet/v1/devices/dev_apache_1/registrations/pass.com.threedigitsoftware.loyalty/{$card->token}",
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'REDIRECT_HTTP_AUTHORIZATION' => "ApplePass {$card->token}",
            ],
            json_encode(['pushToken' => 'apns_token_12345'])
        )->assertStatus(201);

        $this->assertDatabaseHas('wallet_registrations', [
            'device_library_identifier' => 'dev_apache_1',
            'serial_number' => $card->token,
            'push_token' => 'apns_token_12345',
        ]);

        // Dashboard "Send Location Notification Now" pushes the branch nearby_message to all cards and toggles invisible marker on repeat clicks
        $branch = \App\Models\Branch::create([
            'shop_id' => $shop->id,
            'name' => 'Qura Al-Sham Branch',
            'latitude' => 33.5530905,
            'longitude' => 36.1296129,
            'nearby_message' => 'hi come to us',
            'status' => 'active',
        ]);
        $owner = User::create([
            'name' => 'Cafe Owner',
            'email' => 'owner@apache-cafe.test',
            'password' => bcrypt('password123'),
            'shop_id' => $shop->id,
        ]);
        $owner->assignRole('Shop Owner');

        $this->actingAs($owner);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('shop'));
        \Filament\Facades\Filament::setTenant($shop);

        \Livewire\Livewire::test(\App\Filament\Shop\Pages\WalletNotifications::class)
            ->set('selectedBranchId', $branch->id)
            ->call('sendLocationNotification');

        $this->assertSame('hi come to us', $card->fresh()->wallet_message);

        // Clicking a second time appends invisible zero-width space so Apple Wallet changeMessage always pops a new Lock Screen alert
        \Livewire\Livewire::test(\App\Filament\Shop\Pages\WalletNotifications::class)
            ->set('selectedBranchId', $branch->id)
            ->call('sendLocationNotification');

        $this->assertSame("hi come to us\u{200B}", $card->fresh()->wallet_message);

        // Verify Apple PassKit If-Modified-Since caching returns 304 Not Modified when unchanged, and 200 after a new notification
        $firstPassRes = $this->withHeaders([
            'Authorization' => "ApplePass {$card->token}",
        ])->get("/api/apple-wallet/v1/passes/pass.com.threedigitsoftware.loyalty/{$card->token}");
        $firstPassRes->assertStatus(200);

        $lastModified = $firstPassRes->headers->get('Last-Modified');
        $this->assertNotEmpty($lastModified);

        // Repeat GET with If-Modified-Since equal to Last-Modified must return 304 Not Modified
        $this->withHeaders([
            'Authorization' => "ApplePass {$card->token}",
            'If-Modified-Since' => $lastModified,
        ])->get("/api/apple-wallet/v1/passes/pass.com.threedigitsoftware.loyalty/{$card->token}")
            ->assertStatus(304);

        // Even if updated_at is bumped without changing pass content, If-Modified-Since still returns 304 Not Modified
        $card->forceFill(['updated_at' => now()->addMinutes(5)])->save();
        $this->withHeaders([
            'Authorization' => "ApplePass {$card->token}",
            'If-Modified-Since' => $lastModified,
        ])->get("/api/apple-wallet/v1/passes/pass.com.threedigitsoftware.loyalty/{$card->token}")
            ->assertStatus(304);

        // listUpdates with passesUpdatedSince equal to lastUpdated must return 204 No Content
        $updatesRes = $this->getJson("/api/apple-wallet/v1/devices/dev_apache_1/registrations/pass.com.threedigitsoftware.loyalty");
        $updatesRes->assertStatus(200);
        $lastUpdatedTag = $updatesRes->json('lastUpdated');

        $this->getJson("/api/apple-wallet/v1/devices/dev_apache_1/registrations/pass.com.threedigitsoftware.loyalty?passesUpdatedSince={$lastUpdatedTag}")
            ->assertStatus(204);

        // Pushing a new notification advances updated_at by >= 1s so If-Modified-Since now returns 200 with updated pass
        app(\App\Services\WalletPassService::class)->sendPassNotification($card->fresh(), 'Apache Auth Cafe', 'New Offer!');

        $this->withHeaders([
            'Authorization' => "ApplePass {$card->token}",
            'If-Modified-Since' => $lastModified,
        ])->get("/api/apple-wallet/v1/passes/pass.com.threedigitsoftware.loyalty/{$card->token}")
            ->assertStatus(200);
    }

    public function test_super_admin_can_manage_wallet_and_location_notifications_across_shops(): void
    {
        $shopA = Shop::create(['name' => 'Alpha Cafe', 'status' => 'active']);
        $shopB = Shop::create(['name' => 'Beta Salon', 'status' => 'active']);

        \App\Models\Branch::create([
            'shop_id' => $shopA->id,
            'name' => 'Alpha Main',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'nearby_message' => 'Stop by Alpha Cafe!',
            'status' => 'active',
        ]);

        $campA = LoyaltyCampaign::create(['shop_id' => $shopA->id, 'name' => 'Alpha VIP', 'required_purchases_count' => 6, 'reward_name' => 'Free Latte', 'status' => 'active']);
        $campB = LoyaltyCampaign::create(['shop_id' => $shopB->id, 'name' => 'Beta VIP', 'required_purchases_count' => 6, 'reward_name' => 'Free Cut', 'status' => 'active']);

        $cust = Customer::create(['name' => 'Rami', 'phone' => '+963944887766', 'status' => 'active']);
        $cardA = LoyaltyCard::create(['customer_id' => $cust->id, 'shop_id' => $shopA->id, 'campaign_id' => $campA->id, 'token' => Str::random(32), 'current_stamps_count' => 1, 'reward_status' => 'not_ready']);
        $cardB = LoyaltyCard::create(['customer_id' => $cust->id, 'shop_id' => $shopB->id, 'campaign_id' => $campB->id, 'token' => Str::random(32), 'current_stamps_count' => 2, 'reward_status' => 'not_ready']);

        $superAdmin = User::create([
            'name' => 'Platform Admin',
            'email' => 'super@threedigitsoftware.test',
            'password' => bcrypt('password123'),
        ]);
        $superAdmin->assignRole('Super Admin');

        $shopOwner = User::create([
            'name' => 'Shop Owner Only',
            'email' => 'owner@alpha.test',
            'password' => bcrypt('password123'),
            'shop_id' => $shopA->id,
        ]);
        $shopOwner->assignRole('Shop Owner');

        // Shop Owner cannot access Super Admin notification center
        $this->actingAs($shopOwner)
            ->get('/admin/wallet-notifications')
            ->assertStatus(403);

        // Super Admin can access /admin/wallet-notifications
        $this->actingAs($superAdmin)
            ->get('/admin/wallet-notifications')
            ->assertStatus(200)
            ->assertSee('Alpha Cafe')
            ->assertSee('Beta Salon');

        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        // Super Admin sends scoped location notification to Shop A only
        \Livewire\Livewire::test(\App\Filament\Pages\WalletNotifications::class)
            ->set('selectedShopId', (string) $shopA->id)
            ->call('sendLocationNotification');

        $this->assertSame('Stop by Alpha Cafe!', $cardA->fresh()->wallet_message);
        $this->assertNull($cardB->fresh()->wallet_message);

        // Super Admin sends platform-wide broadcast to ALL active shops
        \Livewire\Livewire::test(\App\Filament\Pages\WalletNotifications::class)
            ->set('selectedShopId', 'all')
            ->set('titleText', 'ThreeDigits Loyalty')
            ->set('messageText', 'Happy Holidays!')
            ->call('sendBroadcast');

        $this->assertSame('Happy Holidays!', $cardA->fresh()->wallet_message);
        $this->assertSame('Happy Holidays!', $cardB->fresh()->wallet_message);

        // Soft-deleted cards are excluded from Admin WalletNotifications counts & broadcasts
        $deletedCard = LoyaltyCard::create(['customer_id' => $cust->id, 'shop_id' => $shopA->id, 'campaign_id' => $campA->id, 'token' => Str::random(32), 'current_stamps_count' => 0, 'reward_status' => 'not_ready']);
        $deletedCard->delete();

        \Livewire\Livewire::test(\App\Filament\Pages\WalletNotifications::class)
            ->set('selectedShopId', (string) $shopA->id)
            ->assertViewHas('totalCards', 1)
            ->call('sendLocationNotification');

        $this->assertNull($deletedCard->fresh()->wallet_message);
    }

    public function test_birthday_country_phone_mask_google_wallet_parity_and_qr_scanner_phone_autocomplete(): void
    {
        Mail::fake();

        $shop = Shop::create([
            'name' => 'Roast & Co Coffee',
            'status' => 'active',
            'card_bg_color' => '#2C1B18',
            'card_accent_color' => '#8E3B20',
            'card_text_color' => '#FFFFFF',
        ]);
        $campaign = LoyaltyCampaign::create([
            'shop_id' => $shop->id,
            'name' => 'Roast Club',
            'required_purchases_count' => 8,
            'reward_name' => 'Free Cortado',
            'status' => 'active',
        ]);

        // 1. Invalid phone length / prefix for Syria (+963 requires 9 digits starting with 9) is rejected cleanly
        $this->from(route('shop.join', $shop->slug))
            ->post(route('shop.join.store', $shop->slug), [
                'name' => 'Bad Phone User',
                'country_code' => '+963',
                'phone' => '123 45',
            ])
            ->assertRedirect(route('shop.join', $shop->slug))
            ->assertSessionHasErrors('phone');

        // 2. Masked Syrian phone ('944 556 677') + birthday ('1996-05-14') registers customer & renders birthday on loyalty card
        $joinRes = $this->post(route('shop.join.store', $shop->slug), [
            'name' => 'Nour Al-Sham',
            'email' => 'nour@example.test',
            'birthday' => '1996-05-14',
            'country_code' => '+963',
            'phone' => '944 556 677',
        ]);

        $customer = Customer::where('phone', '+963944556677')->firstOrFail();
        $this->assertSame('1996-05-14', $customer->formattedBirthday());

        $card = LoyaltyCard::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('shop_id', $shop->id)
            ->firstOrFail();

        $joinRes->assertRedirect(route('loyalty-card.show', ['token' => $card->token, 'joined' => 1]));

        $this->get(route('loyalty-card.show', $card->token))
            ->assertStatus(200)
            ->assertSee('Nour Al-Sham')
            ->assertSee('1996-05-14');

        // 3. Apple Wallet & Google Wallet parity: both contain BIRTHDAY, STAMPS, REWARD, custom colors, and visual stamp strip image
        $this->getJson(route('loyalty-card.apple-payload', $card->token))
            ->assertStatus(200)
            ->assertJsonPath('storeCard.secondaryFields.1.key', 'birthday')
            ->assertJsonPath('storeCard.secondaryFields.1.value', '1996-05-14');

        $this->get(route('loyalty-card.wallet-strip', $card->token))
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');

        $googleSaveUrl = app(\App\Services\WalletPassService::class)
            ->generateGoogleWalletSaveUrl($card->load(['customer', 'shop', 'campaign']), route('loyalty-card.show', $card->token));
        $jwt = substr($googleSaveUrl, strlen('https://pay.google.com/gp/v/save/'));
        $jwtParts = explode('.', $jwt);
        $claims = json_decode((string) base64_decode(strtr($jwtParts[1], '-_', '+/')), true);

        $gClass = $claims['payload']['loyaltyClasses'][0];
        $gObj = $claims['payload']['loyaltyObjects'][0];

        $this->assertSame('#2C1B18', $gClass['hexBackgroundColor']);
        $this->assertSame('0 / 8', $gObj['loyaltyPoints']['balance']['string']);
        $this->assertSame('Free Cortado', $gObj['secondaryLoyaltyPoints']['balance']['string']);
        $this->assertStringContainsString("/card/{$card->token}/wallet/strip.png", $gObj['heroImage']['sourceUri']['uri']);

        $headersById = collect($gObj['textModulesData'])->keyBy('id');
        $this->assertSame('1996-05-14', $headersById['birthday']['body']);
        $this->assertSame('Nour Al-Sham', $headersById['member']['body']);

        // 4. Shop Owner QRScanner phone autocomplete shows matching options on partial digits & selects card in 1 click
        $owner = User::create([
            'name' => 'Roast Owner',
            'email' => 'owner@roast.test',
            'password' => bcrypt('password123'),
            'shop_id' => $shop->id,
        ]);
        $owner->assignRole('Shop Owner');

        $this->actingAs($owner);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('shop'));
        \Filament\Facades\Filament::setTenant($shop);

        $scanner = \Livewire\Livewire::test(\App\Filament\Shop\Pages\QRScanner::class)
            ->set('phone', '094455')
            ->assertSee('Nour Al-Sham')
            ->assertSee('+963944556677')
            ->call('selectCard', $card->id);

        $this->assertSame($card->id, $scanner->get('scannedCard')?->id);
        $scanner->assertSee('1996-05-14');

        // 5. Broadcast & Nearby Notification Templates work in Shop WalletNotifications and allow custom overrides
        $branch = \App\Models\Branch::create([
            'shop_id' => $shop->id,
            'name' => 'Roast Main',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => 'active',
        ]);

        \Livewire\Livewire::test(\App\Filament\Shop\Pages\WalletNotifications::class)
            ->call('applyBroadcastTemplate', 'double_stamps')
            ->assertSet('messageText', \App\Support\NotificationTemplates::broadcast($shop->name)['double_stamps']['message'])
            ->call('applyNearbyTemplate', 'reward_waiting')
            ->set('selectedBranchId', $branch->id)
            ->call('sendLocationNotification');

        $expectedNearby = \App\Support\NotificationTemplates::nearby($shop->name)['reward_waiting']['message'];
        $this->assertSame($expectedNearby, $branch->fresh()->nearby_message);
        $this->assertSame($expectedNearby, $card->fresh()->wallet_message);
    }

    public function test_shop_sees_only_its_own_customers_and_admin_sees_linked_shops(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Super Admin']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Shop Owner']);

        $shopA = Shop::create(['name' => 'Cedar Cafe', 'status' => 'active']);
        $shopB = Shop::create(['name' => 'Velvet Salon', 'status' => 'active']);

        $campA = LoyaltyCampaign::create([
            'shop_id' => $shopA->id,
            'name' => 'Cedar Stamps',
            'required_purchases_count' => 8,
            'reward_name' => 'Free Espresso',
            'status' => 'active',
        ]);
        $campB = LoyaltyCampaign::create([
            'shop_id' => $shopB->id,
            'name' => 'Velvet Stamps',
            'required_purchases_count' => 6,
            'reward_name' => 'Free Blowout',
            'status' => 'active',
        ]);

        $clientA = Customer::create(['name' => 'Client Alpha', 'phone' => '+966501111111', 'status' => 'active']);
        $clientB = Customer::create(['name' => 'Client Beta', 'phone' => '+966502222222', 'status' => 'active']);
        $clientBoth = Customer::create(['name' => 'Client Shared', 'phone' => '+966503333333', 'status' => 'active']);

        LoyaltyCard::create([
            'customer_id' => $clientA->id,
            'shop_id' => $shopA->id,
            'campaign_id' => $campA->id,
            'token' => \Illuminate\Support\Str::random(32),
            'current_stamps_count' => 1,
            'reward_status' => 'not_ready',
        ]);
        LoyaltyCard::create([
            'customer_id' => $clientB->id,
            'shop_id' => $shopB->id,
            'campaign_id' => $campB->id,
            'token' => \Illuminate\Support\Str::random(32),
            'current_stamps_count' => 2,
            'reward_status' => 'not_ready',
        ]);
        LoyaltyCard::create([
            'customer_id' => $clientBoth->id,
            'shop_id' => $shopA->id,
            'campaign_id' => $campA->id,
            'token' => \Illuminate\Support\Str::random(32),
            'current_stamps_count' => 3,
            'reward_status' => 'not_ready',
        ]);
        LoyaltyCard::create([
            'customer_id' => $clientBoth->id,
            'shop_id' => $shopB->id,
            'campaign_id' => $campB->id,
            'token' => \Illuminate\Support\Str::random(32),
            'current_stamps_count' => 4,
            'reward_status' => 'not_ready',
        ]);

        $ownerA = User::create([
            'name' => 'Cedar Owner',
            'email' => 'owner@cedar.test',
            'password' => bcrypt('password123'),
            'shop_id' => $shopA->id,
        ]);
        $ownerA->assignRole('Shop Owner');

        // 1. Shop A sees ONLY Client Alpha & Client Shared — NEVER Client Beta
        $this->actingAs($ownerA);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('shop'));
        \Filament\Facades\Filament::setTenant($shopA);

        $shopAIds = \App\Filament\Shop\Resources\Customers\CustomerResource::getEloquentQuery()
            ->pluck('customers.id')
            ->all();

        $this->assertContains($clientA->id, $shopAIds);
        $this->assertContains($clientBoth->id, $shopAIds);
        $this->assertNotContains($clientB->id, $shopAIds);

        // Policy also blocks Owner A from viewing/updating/deleting Client Beta
        $this->assertTrue($ownerA->can('view', $clientA));
        $this->assertTrue($ownerA->can('update', $clientA));
        $this->assertFalse($ownerA->can('view', $clientB));
        $this->assertFalse($ownerA->can('update', $clientB));
        $this->assertFalse($ownerA->can('delete', $clientB));

        $this->get("/shop/{$shopA->id}/customers")
            ->assertStatus(200)
            ->assertSee('Client Alpha')
            ->assertSee('Client Shared')
            ->assertDontSee('Client Beta');

        $this->get("/shop/{$shopA->id}/customers/{$clientB->id}/edit")
            ->assertStatus(404);

        // 2. Super Admin sees ALL clients and which shop(s) each client is linked to
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin-clients@threedigitsoftware.test',
            'password' => bcrypt('password123'),
        ]);
        $admin->assignRole('Super Admin');

        $this->flushSession();
        $this->actingAs($admin);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Filament\Facades\Filament::setTenant(null);

        $this->assertEqualsCanonicalizing(
            ['Cedar Cafe', 'Velvet Salon'],
            $clientBoth->shops()->pluck('shops.name')->all()
        );

        $this->get('/admin/customers')
            ->assertStatus(200)
            ->assertSee('Client Alpha')
            ->assertSee('Client Beta')
            ->assertSee('Client Shared')
            ->assertSee('Cedar Cafe')
            ->assertSee('Velvet Salon');
    }

    public function test_admin_can_view_and_edit_all_shop_data_locations_logo_and_clients(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Super Admin']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Shop Owner']);

        $shop = Shop::create([
            'name' => 'Golden Bean Coffee',
            'category' => 'cafe',
            'phone' => '+966509998877',
            'email' => 'hello@goldenbean.test',
            'city' => 'Riyadh',
            'country' => 'Saudi Arabia',
            'address' => 'Olaya Street 12',
            'card_bg_color' => '#2C1B18',
            'card_accent_color' => '#8E3B20',
            'card_text_color' => '#FFFFFF',
            'status' => 'active',
        ]);

        $branch = \App\Models\Branch::create([
            'shop_id' => $shop->id,
            'name' => 'Olaya Flagship',
            'address' => 'Olaya Street 12',
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'nearby_message' => 'Fresh espresso waiting!',
            'status' => 'active',
        ]);

        $campaign = LoyaltyCampaign::create([
            'shop_id' => $shop->id,
            'name' => 'Bean Club',
            'required_purchases_count' => 8,
            'reward_name' => 'Free Latte',
            'status' => 'active',
        ]);

        $client = Customer::create([
            'name' => 'Lina Hassan',
            'phone' => '+966504445566',
            'email' => 'lina@example.test',
            'status' => 'active',
        ]);

        LoyaltyCard::create([
            'customer_id' => $client->id,
            'shop_id' => $shop->id,
            'campaign_id' => $campaign->id,
            'token' => \Illuminate\Support\Str::random(32),
            'current_stamps_count' => 5,
            'reward_status' => 'not_ready',
        ]);

        $staff = User::create([
            'name' => 'Tariq Manager',
            'email' => 'tariq@goldenbean.test',
            'password' => bcrypt('password123'),
            'shop_id' => $shop->id,
            'branch_id' => $branch->id,
        ]);
        $staff->assignRole('Shop Owner');

        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin-shopedit@threedigitsoftware.test',
            'password' => bcrypt('password123'),
        ]);
        $admin->assignRole('Super Admin');

        $this->actingAs($admin);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        $this->get('/admin/shops')
            ->assertStatus(200)
            ->assertSee('Golden Bean Coffee')
            ->assertSee('Riyadh');

        $this->get("/admin/shops/{$shop->id}/edit")
            ->assertStatus(200)
            ->assertSee('Golden Bean Coffee')
            ->assertSee('Olaya Street 12');

        // Verify all 5 Relation Managers render the shop's branches/locations, clients, cards, campaigns, and staff
        \Livewire\Livewire::test(\App\Filament\Resources\Shops\RelationManagers\BranchesRelationManager::class, [
            'ownerRecord' => $shop,
            'pageClass' => \App\Filament\Resources\Shops\Pages\EditShop::class,
        ])->assertSee('Olaya Flagship')->assertSee('24.7136');

        \Livewire\Livewire::test(\App\Filament\Resources\Shops\RelationManagers\CustomersRelationManager::class, [
            'ownerRecord' => $shop,
            'pageClass' => \App\Filament\Resources\Shops\Pages\EditShop::class,
        ])->assertSee('Lina Hassan')->assertSee('+966504445566');

        \Livewire\Livewire::test(\App\Filament\Resources\Shops\RelationManagers\LoyaltyCardsRelationManager::class, [
            'ownerRecord' => $shop,
            'pageClass' => \App\Filament\Resources\Shops\Pages\EditShop::class,
        ])->assertSee('Lina Hassan')->assertSee('Bean Club');

        \Livewire\Livewire::test(\App\Filament\Resources\Shops\RelationManagers\LoyaltyCampaignsRelationManager::class, [
            'ownerRecord' => $shop,
            'pageClass' => \App\Filament\Resources\Shops\Pages\EditShop::class,
        ])->assertSee('Bean Club')->assertSee('Free Latte');

        \Livewire\Livewire::test(\App\Filament\Resources\Shops\RelationManagers\UsersRelationManager::class, [
            'ownerRecord' => $shop,
            'pageClass' => \App\Filament\Resources\Shops\Pages\EditShop::class,
        ])->assertSee('Tariq Manager')->assertSee('tariq@goldenbean.test');
    }
}
