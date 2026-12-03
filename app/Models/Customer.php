<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'phone', 'email', 'birthday', 'gender', 'language', 'status', 'avatar'];

    protected function casts(): array
    {
        return [
            'birthday' => 'date:Y-m-d',
        ];
    }

    public function formattedBirthday(): ?string
    {
        if (! $this->birthday) {
            return null;
        }

        return $this->birthday->format('Y-m-d');
    }

    public function isBirthdayToday(): bool
    {
        if (! $this->birthday) {
            return false;
        }

        return $this->birthday->format('m-d') === now()->format('m-d');
    }

    public function loyaltyCards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class);
    }

    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class);
    }
}
