<?php

namespace Webkul\Sales\Providers;

use Webkul\Core\Providers\CoreModuleServiceProvider;
use Webkul\Sales\Models\DownloadableLinkPurchased;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\InvoiceItem;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderAddress;
use Webkul\Sales\Models\OrderComment;
use Webkul\Sales\Models\OrderItem;
use Webkul\Sales\Models\OrderItemLifecycleStageView;
use Webkul\Sales\Models\OrderLifecycleStageView;
use Webkul\Sales\Models\OrderPayment;
use Webkul\Sales\Models\OrderTransaction;
use Webkul\Sales\Models\Quotation;
use Webkul\Sales\Models\QuotationItem;
use Webkul\Sales\Models\Refund;
use Webkul\Sales\Models\RefundItem;
use Webkul\Sales\Models\Shipment;
use Webkul\Sales\Models\ShipmentItem;

class ModuleServiceProvider extends CoreModuleServiceProvider
{
    /**
     * Models.
     *
     * @var array
     */
    protected $models = [
        DownloadableLinkPurchased::class,
        Invoice::class,
        InvoiceItem::class,
        Order::class,
        OrderAddress::class,
        OrderComment::class,
        OrderItem::class,
        OrderItemLifecycleStageView::class,
        OrderLifecycleStageView::class,
        OrderPayment::class,
        OrderTransaction::class,
        Quotation::class,
        QuotationItem::class,
        Refund::class,
        RefundItem::class,
        Shipment::class,
        ShipmentItem::class,
    ];
}
