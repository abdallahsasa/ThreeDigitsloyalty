<?php

namespace App\Filament\Shop\Resources\Customers\Pages;

use App\Filament\Shop\Resources\Customers\CustomerResource;
use App\Models\LoyaltyCampaign;
use App\Models\LoyaltyCard;
use App\Models\Scopes\ShopIsolationScope;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    protected function afterCreate(): void
    {
        $shop = Filament::getTenant();
        $customer = $this->record;

        if (! $shop || ! $customer) {
            return;
        }

        $campaign = LoyaltyCampaign::withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->where('status', 'active')
            ->latest()
            ->first();

        if (! $campaign) {
            $campaign = LoyaltyCampaign::withoutGlobalScopes()->create([
                'shop_id' => $shop->id,
                'name' => 'VIP Loyalty Card',
                'type' => 'stamps',
                'required_purchases_count' => 8,
                'reward_name' => 'Free Signature Reward',
                'status' => 'active',
            ]);
        }

        LoyaltyCard::withoutGlobalScope(ShopIsolationScope::class)->firstOrCreate(
            [
                'customer_id' => $customer->id,
                'shop_id' => $shop->id,
                'campaign_id' => $campaign->id,
            ],
            [
                'token' => Str::random(32),
                'current_stamps_count' => 0,
                'reward_status' => 'not_ready',
                'last_activity_date' => now(),
            ]
        );
    }
}
