<?php

namespace Webkul\Admin\Http\Controllers\Sales;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Services\OrderItemModificationService;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderItem;

class OrderItemModificationController extends Controller
{
    public function __construct(
        protected OrderItemModificationService $modificationService
    ) {}

    /**
     * Get eligible replacement options (same-product variants & same-category products).
     */
    public function replacementOptions(Request $request, int $orderId, int $itemId): JsonResponse
    {
        $order = Order::findOrFail($orderId);
        $item = OrderItem::with('children')->where('order_id', $order->id)->findOrFail($itemId);

        try {
            $options = $this->modificationService->getReplacementOptions(
                $order,
                $item,
                $request->query('search')
            );

            return response()->json([
                'success' => true,
                'data' => $options,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Cancel a single order item and refund to customer wallet when applicable.
     */
    public function cancel(Request $request, int $orderId, int $itemId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'reason.required' => 'يرجى إدخال سبب إلغاء المنتج.',
        ]);

        $order = Order::findOrFail($orderId);
        $item = OrderItem::where('order_id', $order->id)->findOrFail($itemId);
        $adminId = auth()->guard('admin')->id();

        try {
            $result = $this->modificationService->cancelItem($order, $item, $validated['reason'], $adminId);

            $message = 'تم إلغاء المنتج من الطلب بنجاح.';
            if ($result['refunded_to_wallet'] > 0) {
                $message .= ' وتم إرجاع مبلغ '.core()->formatBasePrice($result['refunded_to_wallet']).' إلى محفظة العميل.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Replace an order item with an alternative variant or same-category product.
     */
    public function replace(Request $request, int $orderId, int $itemId): JsonResponse
    {
        $validated = $request->validate([
            'new_product_id' => ['required', 'integer', 'exists:products,id'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'new_product_id.required' => 'يرجى اختيار المنتج البديل.',
            'reason.required' => 'يرجى إدخال سبب تغيير المنتج.',
        ]);

        $order = Order::findOrFail($orderId);
        $item = OrderItem::where('order_id', $order->id)->findOrFail($itemId);
        $adminId = auth()->guard('admin')->id();

        try {
            $result = $this->modificationService->replaceItem(
                $order,
                $item,
                (int) $validated['new_product_id'],
                $validated['reason'],
                $adminId
            );

            $message = 'تم استبدال المنتج في الطلب بنجاح.';
            if ($result['refunded_diff_to_wallet'] > 0) {
                $message .= ' وتم إرجاع فرق السعر ('.core()->formatBasePrice($result['refunded_diff_to_wallet']).') إلى محفظة العميل.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
