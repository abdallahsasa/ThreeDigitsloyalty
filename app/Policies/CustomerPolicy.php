<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\Scopes\ShopIsolationScope;
use App\Models\User;
use Filament\Facades\Filament;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('Shop Owner') || $user->hasRole('Cashier');
    }

    public function view(User $user, Customer $customer): bool
    {
        if (! ($user->hasRole('Shop Owner') || $user->hasRole('Cashier'))) {
            return false;
        }

        return $this->belongsToUserShop($user, $customer);
    }

    public function create(User $user): bool
    {
        return $user->hasRole('Shop Owner') || $user->hasRole('Cashier');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->hasRole('Shop Owner') && $this->belongsToUserShop($user, $customer);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->hasRole('Shop Owner') && $this->belongsToUserShop($user, $customer);
    }

    protected function belongsToUserShop(User $user, Customer $customer): bool
    {
        $shopId = Filament::getTenant()?->id ?? $user->shop_id;

        if (! $shopId) {
            return false;
        }

        return $customer->loyaltyCards()
            ->withoutGlobalScope(ShopIsolationScope::class)
            ->where('shop_id', $shopId)
            ->exists();
    }
}