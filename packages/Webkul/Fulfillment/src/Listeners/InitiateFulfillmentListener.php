<?php

namespace Webkul\Fulfillment\Listeners;

use Illuminate\Support\Facades\Log;
use Webkul\Fulfillment\Events\OrderAccepted;

class InitiateFulfillmentListener
{
    /**
     * Legacy v1 fulfillment saga is isolated in favor of Procurement V2.
     */
    public function handle(OrderAccepted $event): void
    {
        Log::info('[Fulfillment V1 Isolated] Skipped legacy triggerFulfillmentSaga for Order #'.$event->orderId.' (handled by Procurement V2).');
    }
}
