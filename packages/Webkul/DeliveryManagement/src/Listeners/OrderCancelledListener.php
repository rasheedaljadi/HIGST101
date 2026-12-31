<?php

namespace Webkul\DeliveryManagement\Listeners;

use Illuminate\Support\Facades\Log;
use Webkul\DeliveryManagement\Models\DeliveryAssignment;
use Webkul\Sales\Contracts\Order;

class OrderCancelledListener
{
    /**
     * Cancel any non-terminal delivery assignment when its order is canceled.
     */
    public function handle(Order $order): void
    {
        try {
            $assignments = DeliveryAssignment::where('order_id', $order->id)
                ->whereNotIn('status', [
                    DeliveryAssignment::STATUS_DELIVERED,
                    DeliveryAssignment::STATUS_RETURNED_TO_HAYEST,
                    DeliveryAssignment::STATUS_CANCELLED,
                ])
                ->get();

            foreach ($assignments as $assignment) {
                $existingNotes = trim((string) $assignment->notes);
                $cancelNote = 'تم إلغاء مهمة التوصيل تلقائياً بسبب إلغاء الطلب #'.$order->increment_id;

                $assignment->update([
                    'status' => DeliveryAssignment::STATUS_CANCELLED,
                    'notes' => $existingNotes ? $existingNotes."\n".$cancelNote : $cancelNote,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error("[Delivery] Failed to cancel DeliveryAssignment for Order #{$order->id}: ".$e->getMessage());
        }
    }
}
