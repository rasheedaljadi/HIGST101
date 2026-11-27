<?php

namespace Webkul\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Product\Models\ProductProxy;
use Webkul\Sales\Contracts\QuotationItem as QuotationItemContract;

class QuotationItem extends Model implements QuotationItemContract
{
    /**
     * Table name.
     *
     * @var string
     */
    protected $table = 'quotation_items';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'quotation_id',
        'product_id',
        'sku',
        'name',
        'description',
        'image_url',
        'qty',
        'price',
        'base_price',
        'custom_price',
        'base_custom_price',
        'total',
        'base_total',
        'additional',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'additional' => 'array',
        'qty' => 'integer',
        'price' => 'decimal:4',
        'custom_price' => 'decimal:4',
        'total' => 'decimal:4',
    ];

    /**
     * Get the quotation that owns the item.
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(QuotationProxy::modelClass(), 'quotation_id');
    }

    /**
     * Get the associated product.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(ProductProxy::modelClass(), 'product_id');
    }
}
