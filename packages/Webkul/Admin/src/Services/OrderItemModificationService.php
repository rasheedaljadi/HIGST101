<?php

namespace Webkul\Admin\Services;

use Illuminate\Support\Facades\DB;
use Webkul\DeliveryManagement\Models\DeliveryAssignment;
use Webkul\Fulfillment\Models\OrderAllocation;
use Webkul\Procurement\Models\ExternalPlatformOrder;
use Webkul\Procurement\Models\ProcurementDemand;
use Webkul\Procurement\Models\ProcurementDemandAllocation;
use Webkul\Procurement\Models\SupplierPurchaseOrder;
use Webkul\Procurement\Services\ProcurementDemandService;
use Webkul\Product\Models\Product;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderComment;
use Webkul\Sales\Models\OrderItem;
use Webkul\Sales\Repositories\OrderItemRepository;
use Webkul\Wallet\Models\WalletTransaction;
use Webkul\Wallet\Repositories\WalletAccountRepository;
use Webkul\Wallet\Services\WalletService;

class OrderItemModificationService
{
    protected const WALLET_REFUND_METHODS = [
        'offline_payments',
        'moneytransfer',
        'wallet',
        'hayest_wallet',
    ];

    public function __construct(
        protected OrderItemRepository $orderItemRepository,
        protected WalletAccountRepository $walletAccountRepository,
        protected WalletService $walletService,
        protected ProcurementDemandService $procurementDemandService
    ) {}

    /**
     * Check whether an order item can be cancelled or replaced by admin.
     *
     * @return array{eligible: bool, reason: ?string}
     */
    public function checkEligibility(Order $order, OrderItem $item): array
    {
        if ((int) $item->order_id !== (int) $order->id || $item->parent_id !== null) {
            return [
                'eligible' => false,
                'reason' => 'العنصر غير صالح أو لا ينتمي لهذا الطلب.',
            ];
        }

        $activeQty = (int) $item->qty_ordered - (int) $item->qty_canceled - (int) $item->qty_refunded;
        if ($activeQty <= 0) {
            return [
                'eligible' => false,
                'reason' => 'هذا المنتج ملغى أو مسترد بالفعل.',
            ];
        }

        if (in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_PENDING_PAYMENT], true)) {
            return [
                'eligible' => false,
                'reason' => 'لا يمكن تغيير أو إلغاء المنتج قبل قبول الطلب من الإدارة.',
            ];
        }

        if (in_array($order->status, [Order::STATUS_COMPLETED, Order::STATUS_CLOSED, Order::STATUS_CANCELED], true)) {
            return [
                'eligible' => false,
                'reason' => 'لا يمكن تعديل أو إلغاء منتج في طلب مكتمل أو مغلق أو ملغى.',
            ];
        }

        if ((int) $item->qty_shipped >= (int) $item->qty_ordered) {
            return [
                'eligible' => false,
                'reason' => 'تم شحن أو تسليم هذا المنتج للعميل بالفعل.',
            ];
        }

        $isDelivered = DeliveryAssignment::where('order_id', $order->id)
            ->where('status', DeliveryAssignment::STATUS_DELIVERED)
            ->exists();

        if ($isDelivered) {
            return [
                'eligible' => false,
                'reason' => 'تم تسليم الطلب للعميل ولا يمكن تعديل أو إلغاء منتجاته.',
            ];
        }

        // Check AliExpress / Procurement purchase order state
        $itemIds = $this->resolveDemandOrderItemIds($item);
        $demands = ProcurementDemand::whereIn('order_item_id', $itemIds)->get();

        foreach ($demands as $demand) {
            if ($demand->state === ProcurementDemand::STATE_CANCELLED) {
                continue;
            }

            $isOrderedExternally = (int) $demand->qty_ordered_external > 0
                || in_array($demand->state, [
                    ProcurementDemand::STATE_ORDERED,
                    ProcurementDemand::STATE_PARTIALLY_RECEIVED,
                    ProcurementDemand::STATE_FULFILLED,
                ], true);

            if (! $isOrderedExternally) {
                continue;
            }

            if (! $this->isDemandExternalOrderCancelledOrFailed($demand)) {
                return [
                    'eligible' => false,
                    'reason' => 'تم تنفيذ أمر الشراء لهذا المنتج في علي إكسبريس ولم يتم إلغاؤه أو فشله.',
                ];
            }
        }

        return [
            'eligible' => true,
            'reason' => null,
        ];
    }

    /**
     * Cancel a single item from an order and refund to wallet if paid via Bank Transfer or Wallet.
     *
     * @return array{order_status: string, refunded_to_wallet: float, new_grand_total: float}
     */
    public function cancelItem(Order $order, OrderItem $item, string $reason, ?int $adminId = null): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('يرجى إدخال سبب الإلغاء.');
        }

        return DB::transaction(function () use ($order, $item, $reason, $adminId) {
            $order = Order::with(['payment', 'items.children'])->lockForUpdate()->findOrFail($order->id);
            $item = OrderItem::with('children')->lockForUpdate()->findOrFail($item->id);

            $eligibility = $this->checkEligibility($order, $item);
            if (! $eligibility['eligible']) {
                throw new \DomainException($eligibility['reason']);
            }

            $activeQty = (int) $item->qty_ordered - (int) $item->qty_canceled - (int) $item->qty_refunded;
            $baseRefund = $this->calculateItemBaseTotal($item, $activeQty);

            $this->markOrderItemCancelled($item, $activeQty, [
                'cancelled_by_admin_id' => $adminId,
                'cancellation_reason' => $reason,
                'cancelled_at' => now()->toIso8601String(),
            ]);

            $this->cancelItemProcurementAndAllocations($item, $reason, $adminId);

            $order = $this->recalculateOrderTotals($order->fresh('items'));

            $refundedToWallet = 0.0;
            if ($this->shouldRefundToWallet($order) && $baseRefund > 0) {
                $refundedToWallet = $this->creditCustomerWalletOnce(
                    order: $order,
                    amount: $baseRefund,
                    type: WalletTransaction::TYPE_CREDIT_CANCEL,
                    description: "استرداد قيمة إلغاء المنتج ({$item->name}) من الطلب #{$order->increment_id} - السبب: {$reason}",
                    referenceType: 'order_item_cancellation',
                    referenceId: $item->id,
                    adminId: $adminId
                );
            }

            $commentText = "تم إلغاء المنتج ({$item->name} × {$activeQty}) من الطلب بواسطة الإدارة. السبب: {$reason}.";
            if ($refundedToWallet > 0) {
                $this->recordWalletRefundOnOrder($order, $refundedToWallet);
                $commentText .= ' تم إرجاع مبلغ '.number_format($refundedToWallet, 2).' إلى محفظة العميل.';
            }

            OrderComment::create([
                'order_id' => $order->id,
                'comment' => $commentText,
                'customer_notified' => 0,
            ]);

            return [
                'order_status' => $order->status,
                'refunded_to_wallet' => $refundedToWallet,
                'new_grand_total' => (float) $order->base_grand_total,
            ];
        });
    }

    /**
     * Get eligible replacement options (alternative variants of same product & products in same category).
     */
    public function getReplacementOptions(Order $order, OrderItem $item, ?string $search = null): array
    {
        $eligibility = $this->checkEligibility($order, $item);
        if (! $eligibility['eligible']) {
            throw new \DomainException($eligibility['reason']);
        }

        $activeQty = (int) $item->qty_ordered - (int) $item->qty_canceled - (int) $item->qty_refunded;
        $maxPaidBaseTotal = $this->calculateItemBaseTotal($item, $activeQty);

        $orderedProduct = $this->resolveOrderedVariantOrProduct($item);
        $parentProduct = $orderedProduct?->parent ?: $orderedProduct;

        $sameProductVariants = [];
        if ($parentProduct && $parentProduct->type === 'configurable') {
            $variants = $parentProduct->variants()
                ->where('id', '!=', $orderedProduct?->id)
                ->get()
                ->filter(fn ($v) => (bool) $v->status);

            foreach ($variants as $variant) {
                $sameProductVariants[] = $this->formatProductOption($variant, $activeQty, $maxPaidBaseTotal);
            }
        }

        $sameCategoryProducts = [];
        if ($parentProduct) {
            $categoryIds = $parentProduct->categories()->pluck('categories.id')->all();
            if (! empty($categoryIds)) {
                $locale = app()->getLocale();
                $query = Product::query()
                    ->where('id', '!=', $parentProduct->id)
                    ->whereHas('categories', function ($q) use ($categoryIds) {
                        $q->whereIn('categories.id', $categoryIds);
                    })
                    ->whereHas('product_flats', function ($q) use ($locale) {
                        $q->where('status', 1)
                            ->where('visible_individually', 1)
                            ->where('locale', $locale);
                    });

                if (! empty(trim((string) $search))) {
                    $term = '%'.trim((string) $search).'%';
                    $query->where(function ($q) use ($term, $locale) {
                        $q->where('sku', 'like', $term)
                            ->orWhereHas('product_flats', function ($fq) use ($term, $locale) {
                                $fq->where('locale', $locale)
                                    ->where('name', 'like', $term);
                            });
                    });
                }

                $products = $query->limit(25)->get();

                foreach ($products as $prod) {
                    if ($prod->type === 'configurable') {
                        $activeVariants = $prod->variants()->get()->filter(fn ($v) => (bool) $v->status);
                        if ($activeVariants->isEmpty()) {
                            continue;
                        }
                        $formattedVariants = [];
                        foreach ($activeVariants as $v) {
                            $formattedVariants[] = $this->formatProductOption($v, $activeQty, $maxPaidBaseTotal);
                        }
                        $sameCategoryProducts[] = [
                            'id' => $prod->id,
                            'name' => $prod->name,
                            'sku' => $prod->sku,
                            'type' => 'configurable',
                            'image_url' => $prod->base_image_url,
                            'variants' => $formattedVariants,
                        ];
                    } else {
                        $option = $this->formatProductOption($prod, $activeQty, $maxPaidBaseTotal);
                        $option['variants'] = [];
                        $sameCategoryProducts[] = $option;
                    }
                }
            }
        }

        return [
            'active_qty' => $activeQty,
            'max_paid_base_total' => $maxPaidBaseTotal,
            'same_product_variants' => $sameProductVariants,
            'same_category_products' => $sameCategoryProducts,
        ];
    }

    /**
     * Replace an order item with an alternative variant or same-category product.
     *
     * @return array{new_item_id: int, refunded_diff_to_wallet: float, new_grand_total: float}
     */
    public function replaceItem(Order $order, OrderItem $item, int $newProductId, string $reason, ?int $adminId = null): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('يرجى إدخال سبب تغيير المنتج.');
        }

        return DB::transaction(function () use ($order, $item, $newProductId, $reason, $adminId) {
            $order = Order::with(['payment', 'items.children'])->lockForUpdate()->findOrFail($order->id);
            $item = OrderItem::with('children')->lockForUpdate()->findOrFail($item->id);

            $eligibility = $this->checkEligibility($order, $item);
            if (! $eligibility['eligible']) {
                throw new \DomainException($eligibility['reason']);
            }

            $newProduct = Product::with(['parent', 'categories'])->findOrFail($newProductId);
            if ((int) $newProduct->status !== 1) {
                throw new \DomainException('المنتج البديل غير نشط.');
            }

            if ($newProduct->type === 'configurable') {
                throw new \DomainException('يرجى اختيار متغير محدد من المنتج البديل.');
            }

            $orderedProduct = $this->resolveOrderedVariantOrProduct($item);
            if ($orderedProduct && (int) $newProduct->id === (int) $orderedProduct->id) {
                throw new \DomainException('المنتج البديل مطابق للمنتج الحالي.');
            }

            $this->assertReplacementBelongsToSameProductOrCategory($orderedProduct, $newProduct);

            $activeQty = (int) $item->qty_ordered - (int) $item->qty_canceled - (int) $item->qty_refunded;
            $oldBaseTotal = $this->calculateItemBaseTotal($item, $activeQty);

            $newUnitBasePrice = round((float) $newProduct->getTypeInstance()->getMinimalPrice(), 4);
            $newBaseTotal = round($newUnitBasePrice * $activeQty, 4);

            // Enforce user rule: cannot choose a replacement product more expensive than paid value
            if ($newBaseTotal > $oldBaseTotal + 0.0001) {
                throw new \DomainException('لا يمكن اختيار منتج أغلى من القيمة المدفوعة للمنتج الأصلي.');
            }

            // 1. Cancel old item & its procurement demands/allocations
            $this->markOrderItemCancelled($item, $activeQty, [
                'replaced_by_product_id' => $newProduct->id,
                'replaced_by_admin_id' => $adminId,
                'replacement_reason' => $reason,
                'replaced_at' => now()->toIso8601String(),
            ]);

            $this->cancelItemProcurementAndAllocations($item, "استبدال المنتج: {$reason}", $adminId);

            // 2. Create replacement OrderItem (and parent configurable wrapper if variant)
            $newItem = $this->createReplacementOrderItem($order, $item, $newProduct, $activeQty, $newUnitBasePrice, $newBaseTotal);

            // 3. Recalculate order totals (keeping shipping fees intact)
            $order = $this->recalculateOrderTotals($order->fresh('items'));

            // 4. Refund price difference to wallet if cheaper and paid via Bank Transfer or Wallet
            $refundedDiff = 0.0;
            $diff = round($oldBaseTotal - $newBaseTotal, 4);
            if ($diff > 0.0001 && $this->shouldRefundToWallet($order)) {
                $refundedDiff = $this->creditCustomerWalletOnce(
                    order: $order,
                    amount: $diff,
                    type: WalletTransaction::TYPE_CREDIT_REFUND,
                    description: "استرداد فرق السعر عند استبدال ({$item->name}) بـ ({$newProduct->name}) في الطلب #{$order->increment_id}",
                    referenceType: 'order_item_replacement',
                    referenceId: $item->id,
                    adminId: $adminId
                );
            }

            // 5. Generate ProcurementDemand for the new item if order is eligible
            $this->procurementDemandService->processOrderDemands($order->fresh('items'));

            $commentText = "تم استبدال المنتج ({$item->name}) بالمنتج ({$newProduct->name} - SKU: {$newProduct->sku}) × {$activeQty}. السبب: {$reason}.";
            if ($refundedDiff > 0) {
                $this->recordWalletRefundOnOrder($order, $refundedDiff);
                $commentText .= ' تم إرجاع فرق السعر ('.number_format($refundedDiff, 2).') إلى محفظة العميل.';
            }

            OrderComment::create([
                'order_id' => $order->id,
                'comment' => $commentText,
                'customer_notified' => 0,
            ]);

            return [
                'new_item_id' => $newItem->id,
                'refunded_diff_to_wallet' => $refundedDiff,
                'new_grand_total' => (float) $order->base_grand_total,
            ];
        });
    }

    protected function resolveDemandOrderItemIds(OrderItem $item): array
    {
        $ids = [$item->id];
        foreach ($item->children as $child) {
            $ids[] = $child->id;
        }

        return $ids;
    }

    protected function isDemandExternalOrderCancelledOrFailed(ProcurementDemand $demand): bool
    {
        $allocations = ProcurementDemandAllocation::where('procurement_demand_id', $demand->id)
            ->with(['purchaseOrderItem.purchaseOrder', 'purchaseOrderItem.platformOrderItems.platformOrder'])
            ->get();

        if ($allocations->isEmpty()) {
            return false;
        }

        foreach ($allocations as $alloc) {
            $spo = $alloc->purchaseOrderItem?->purchaseOrder;
            $spoCancelledOrFailed = $spo && in_array($spo->state, [
                SupplierPurchaseOrder::STATE_CANCELLED,
                SupplierPurchaseOrder::STATE_PAYMENT_FAILED,
                SupplierPurchaseOrder::STATE_REFUNDED,
            ], true);

            $extItems = $alloc->purchaseOrderItem?->platformOrderItems ?? collect();
            $extAllCancelledOrFailed = $extItems->isNotEmpty() && $extItems->every(function ($extItem) {
                $ext = $extItem->platformOrder;

                return $ext && in_array($ext->normalized_status, [
                    ExternalPlatformOrder::STATUS_CANCELLED,
                    ExternalPlatformOrder::STATUS_SUBMISSION_FAILED,
                    ExternalPlatformOrder::STATUS_SUBMISSION_EXCEPTION,
                ], true);
            });

            if (! $spoCancelledOrFailed && ! $extAllCancelledOrFailed && $alloc->state !== ProcurementDemandAllocation::STATE_CANCELLED) {
                return false;
            }
        }

        return true;
    }

    protected function calculateItemBaseTotal(OrderItem $item, int $qty): float
    {
        $ordered = max(1, (int) $item->qty_ordered);
        $ratio = min(1.0, max(0.0, $qty / $ordered));

        return round(((float) $item->base_total + (float) $item->base_tax_amount - (float) $item->base_discount_amount) * $ratio, 4);
    }

    protected function markOrderItemCancelled(OrderItem $item, int $qty, array $meta): void
    {
        $orderItems = $item->children->isNotEmpty() ? $item->children : collect([$item]);

        foreach ($orderItems as $targetItem) {
            $this->orderItemRepository->returnQtyToProductInventory($targetItem);
            if ($targetItem->id !== $item->id) {
                $targetItem->qty_canceled += $qty;
                $targetItem->save();
            }
        }

        $additional = is_array($item->additional) ? $item->additional : [];
        $item->additional = array_merge($additional, $meta);
        $item->qty_canceled += $qty;
        $item->save();
    }

    protected function cancelItemProcurementAndAllocations(OrderItem $item, string $reason, ?int $adminId): void
    {
        $itemIds = $this->resolveDemandOrderItemIds($item);

        ProcurementDemand::whereIn('order_item_id', $itemIds)
            ->where('state', '!=', ProcurementDemand::STATE_CANCELLED)
            ->update([
                'state' => ProcurementDemand::STATE_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $adminId,
                'cancellation_reason' => $reason,
            ]);

        OrderAllocation::whereIn('order_item_id', $itemIds)
            ->where('state', 'reserved')
            ->update([
                'state' => 'canceled',
                'canceled_qty' => DB::raw('reserved_qty'),
            ]);
    }

    protected function recalculateOrderTotals(Order $order): Order
    {
        $topItems = $order->items->whereNull('parent_id');

        $subTotal = 0.0;
        $baseSubTotal = 0.0;
        $taxAmount = 0.0;
        $baseTaxAmount = 0.0;
        $discountAmount = 0.0;
        $baseDiscountAmount = 0.0;
        $activeQtyTotal = 0;

        foreach ($topItems as $orderItem) {
            $activeQty = max(0, (int) $orderItem->qty_ordered - (int) $orderItem->qty_canceled - (int) $orderItem->qty_refunded);
            if ($activeQty <= 0) {
                continue;
            }

            $ratio = $activeQty / max(1, (int) $orderItem->qty_ordered);
            $activeQtyTotal += $activeQty;

            $subTotal += (float) $orderItem->total * $ratio;
            $baseSubTotal += (float) $orderItem->base_total * $ratio;
            $taxAmount += (float) $orderItem->tax_amount * $ratio;
            $baseTaxAmount += (float) $orderItem->base_tax_amount * $ratio;
            $discountAmount += (float) $orderItem->discount_amount * $ratio;
            $baseDiscountAmount += (float) $orderItem->base_discount_amount * $ratio;
        }

        // Keep shipping fees intact as requested
        $shippingAmount = (float) $order->shipping_amount;
        $baseShippingAmount = (float) $order->base_shipping_amount;

        $order->total_qty_ordered = $activeQtyTotal;
        $order->sub_total = round($subTotal, 4);
        $order->base_sub_total = round($baseSubTotal, 4);
        $order->tax_amount = round($taxAmount, 4);
        $order->base_tax_amount = round($baseTaxAmount, 4);
        $order->discount_amount = round($discountAmount, 4);
        $order->base_discount_amount = round($baseDiscountAmount, 4);
        $order->grand_total = round(max(0, $subTotal + $taxAmount + $shippingAmount - $discountAmount), 4);
        $order->base_grand_total = round(max(0, $baseSubTotal + $baseTaxAmount + $baseShippingAmount - $baseDiscountAmount), 4);

        if ($activeQtyTotal <= 0) {
            $order->status = Order::STATUS_CANCELED;
        }

        $order->save();

        return $order;
    }

    protected function shouldRefundToWallet(Order $order): bool
    {
        if (! $order->customer_id || (float) $order->base_grand_total_invoiced <= 0) {
            return false;
        }

        $method = strtolower(trim((string) ($order->payment?->method ?? '')));

        return in_array($method, self::WALLET_REFUND_METHODS, true);
    }

    protected function creditCustomerWalletOnce(
        Order $order,
        float $amount,
        string $type,
        string $description,
        string $referenceType,
        int $referenceId,
        ?int $adminId
    ): float {
        $alreadyCredited = WalletTransaction::where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->exists();

        if ($alreadyCredited) {
            return 0.0;
        }

        $wallet = $this->walletAccountRepository->getOrCreateForCustomer(
            (int) $order->customer_id,
            $order->base_currency_code ?? 'USD'
        );

        $this->walletService->credit(
            wallet: $wallet,
            amount: $amount,
            type: $type,
            description: $description,
            meta: [
                'order_id' => $order->id,
                'increment_id' => $order->increment_id,
            ],
            referenceType: $referenceType,
            referenceId: $referenceId,
            createdByType: 'admin',
            createdById: $adminId
        );

        return $amount;
    }

    protected function recordWalletRefundOnOrder(Order $order, float $baseAmount): void
    {
        $order->sub_total_refunded = round((float) $order->sub_total_refunded + $baseAmount, 4);
        $order->base_sub_total_refunded = round((float) $order->base_sub_total_refunded + $baseAmount, 4);
        $order->grand_total_refunded = round((float) $order->grand_total_refunded + $baseAmount, 4);
        $order->base_grand_total_refunded = round((float) $order->base_grand_total_refunded + $baseAmount, 4);
        $order->save();
    }

    protected function resolveOrderedVariantOrProduct(OrderItem $item): ?Product
    {
        if ($item->children->isNotEmpty()) {
            return $item->children->first()?->product ?? $item->product;
        }

        return $item->product;
    }

    protected function formatProductOption(Product $product, int $activeQty, float $maxPaidBaseTotal): array
    {
        $unitPrice = round((float) $product->getTypeInstance()->getMinimalPrice(), 4);
        $totalPrice = round($unitPrice * $activeQty, 4);

        $attributesText = '';
        if ($product->parent_id && $product->parent) {
            $superAttrs = $product->parent->super_attributes;
            $parts = [];
            foreach ($superAttrs as $attr) {
                $val = $product->getAttribute($attr->code);
                $opt = $attr->options()->where('id', $val)->first();
                if ($opt) {
                    $parts[] = ($attr->name ?? $attr->code).': '.($opt->label ?? $opt->admin_name ?? $val);
                }
            }
            $attributesText = implode(' | ', $parts);
        }

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'type' => $product->type,
            'attributes_label' => $attributesText,
            'unit_price' => $unitPrice,
            'total_price' => $totalPrice,
            'formatted_unit_price' => core()->formatBasePrice($unitPrice),
            'formatted_total_price' => core()->formatBasePrice($totalPrice),
            'exceeds_paid_limit' => $totalPrice > ($maxPaidBaseTotal + 0.0001),
            'price_diff' => round($maxPaidBaseTotal - $totalPrice, 4),
            'formatted_price_diff' => core()->formatBasePrice(max(0, $maxPaidBaseTotal - $totalPrice)),
            'image_url' => $product->base_image_url,
        ];
    }

    protected function assertReplacementBelongsToSameProductOrCategory(?Product $original, Product $replacement): void
    {
        if (! $original) {
            return;
        }

        $origParent = $original->parent ?: $original;
        $replParent = $replacement->parent ?: $replacement;

        if ((int) $origParent->id === (int) $replParent->id) {
            return;
        }

        $origCats = $origParent->categories()->pluck('categories.id')->all();
        $replCats = $replParent->categories()->pluck('categories.id')->all();

        if (empty(array_intersect($origCats, $replCats))) {
            throw new \DomainException('المنتج البديل يجب أن يكون من متغيرات نفس المنتج أو من نفس الفئة.');
        }
    }

    protected function createReplacementOrderItem(
        Order $order,
        OrderItem $oldItem,
        Product $newProduct,
        int $qty,
        float $unitBasePrice,
        float $baseTotal
    ): OrderItem {
        $isVariant = (bool) ($newProduct->parent_id && $newProduct->parent);
        $topProduct = $isVariant ? $newProduct->parent : $newProduct;

        $attributesMeta = [];
        if ($isVariant) {
            foreach ($topProduct->super_attributes as $attr) {
                $val = $newProduct->getAttribute($attr->code);
                $opt = $attr->options()->where('id', $val)->first();
                if ($opt) {
                    $attributesMeta[$attr->code] = [
                        'attribute_name' => $attr->name ?? $attr->code,
                        'option_id' => $opt->id,
                        'option_label' => $opt->label ?? $opt->admin_name ?? (string) $val,
                    ];
                }
            }
        }

        $newTopItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $topProduct->id,
            'product_type' => get_class($topProduct),
            'sku' => $isVariant ? $newProduct->sku : $topProduct->sku,
            'type' => $topProduct->type,
            'name' => $newProduct->name ?: $topProduct->name,
            'weight' => (float) ($newProduct->weight ?? $topProduct->weight ?? 0),
            'total_weight' => (float) ($newProduct->weight ?? $topProduct->weight ?? 0) * $qty,
            'qty_ordered' => $qty,
            'qty_shipped' => 0,
            'qty_invoiced' => $oldItem->qty_invoiced > 0 ? $qty : 0,
            'qty_canceled' => 0,
            'qty_refunded' => 0,
            'price' => $unitBasePrice,
            'base_price' => $unitBasePrice,
            'total' => $baseTotal,
            'base_total' => $baseTotal,
            'price_incl_tax' => $unitBasePrice,
            'base_price_incl_tax' => $unitBasePrice,
            'total_incl_tax' => $baseTotal,
            'base_total_incl_tax' => $baseTotal,
            'additional' => [
                'product_id' => $topProduct->id,
                'quantity' => $qty,
                'selected_configurable_option' => $isVariant ? $newProduct->id : null,
                'attributes' => $attributesMeta,
                'replaced_from_item_id' => $oldItem->id,
            ],
        ]);

        if ($isVariant) {
            OrderItem::create([
                'order_id' => $order->id,
                'parent_id' => $newTopItem->id,
                'product_id' => $newProduct->id,
                'product_type' => get_class($newProduct),
                'sku' => $newProduct->sku,
                'type' => $newProduct->type,
                'name' => $newProduct->name,
                'weight' => (float) ($newProduct->weight ?? 0),
                'total_weight' => (float) ($newProduct->weight ?? 0) * $qty,
                'qty_ordered' => 0,
                'price' => 0,
                'base_price' => 0,
                'total' => 0,
                'base_total' => 0,
                'additional' => [
                    'replaced_from_item_id' => $oldItem->id,
                ],
            ]);
        }

        return $newTopItem;
    }
}
