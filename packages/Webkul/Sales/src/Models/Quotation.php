<?php

namespace Webkul\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Webkul\Core\Models\ChannelProxy;
use Webkul\Customer\Models\CustomerProxy;
use Webkul\Sales\Contracts\Quotation as QuotationContract;
use Webkul\User\Models\AdminProxy;

class Quotation extends Model implements QuotationContract
{
    /**
     * Table name.
     *
     * @var string
     */
    protected $table = 'quotations';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'quotation_number',
        'status',
        'customer_id',
        'is_manual_customer',
        'customer_name',
        'customer_email',
        'customer_phone',
        'customer_company',
        'customer_address',
        'user_id',
        'channel_id',
        'currency_code',
        'currency_rate',
        'total_qty',
        'sub_total',
        'base_sub_total',
        'discount_percent',
        'discount_amount',
        'base_discount_amount',
        'shipping_amount',
        'base_shipping_amount',
        'tax_amount',
        'base_tax_amount',
        'grand_total',
        'base_grand_total',
        'valid_until',
        'payment_terms',
        'delivery_terms',
        'notes',
        'order_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'is_manual_customer' => 'boolean',
        'valid_until' => 'date',
    ];

    /**
     * Get the quotation items.
     */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationItemProxy::modelClass(), 'quotation_id');
    }

    /**
     * Get the customer associated with quotation.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(CustomerProxy::modelClass(), 'customer_id');
    }

    /**
     * Get the channel associated with quotation.
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(ChannelProxy::modelClass(), 'channel_id');
    }

    /**
     * Get the admin user who created the quotation.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(AdminProxy::modelClass(), 'user_id');
    }

    /**
     * Get the order if converted.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderProxy::modelClass(), 'order_id');
    }

    /**
     * Check if quotation is expired.
     */
    public function isExpired(): bool
    {
        if (! $this->valid_until) {
            return false;
        }

        return $this->valid_until->isPast();
    }

    /**
     * Get subtotal attribute alias.
     */
    public function getSubtotalAttribute(): float
    {
        return (float) ($this->attributes['sub_total'] ?? 0);
    }
}
