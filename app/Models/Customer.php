<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Exceptions\CustomerHasActiveOrdersException;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'email', 'phone'];

    protected static function booted(): void
    {
        // Runs for both soft delete and force delete, wherever delete() is called from.
        static::deleting(function (Customer $customer): void {
            if ($customer->hasActiveOrders()) {
                throw new CustomerHasActiveOrdersException($customer);
            }
        });
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function hasActiveOrders(): bool
    {
        return $this->orders()->whereIn('status', OrderStatus::active())->exists();
    }
}
