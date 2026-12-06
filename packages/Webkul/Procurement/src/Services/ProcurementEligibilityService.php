<?php

namespace Webkul\Procurement\Services;

use App\Models\AliExpressProductImport;
use App\Models\ExternalVariantProjection;
use App\Models\HigestSourceOffer;
use Illuminate\Support\Facades\DB;
use Webkul\Product\Models\ProductProxy;
use Webkul\Sales\Contracts\Order;
use Webkul\Sales\Contracts\OrderItem;

class ProcurementEligibilityService
{
    /**
     * Check if an order is eligible for procurement processing.
     * Confirmed prepaid orders or accepted COD orders are eligible.
     */
    public function isOrderEligible(Order $order): bool
    {
        $paymentMethod = strtolower((string) ($order->payment->method ?? ''));

        if ($paymentMethod === 'cashondelivery') {
            // For COD: check if order is confirmed/accepted
            return in_array(strtolower((string) $order->status), [
                'processing',
                'pending_fulfillment',
                'completed',
                'approved',
            ], true) || ($order->status !== 'canceled' && $order->status !== 'pending');
        }

        // For Prepaid orders: must be paid / invoice generated or processing
        return $order->invoices()->exists() || in_array(strtolower((string) $order->status), [
            'processing',
            'completed',
            'pending_fulfillment',
        ], true);
    }

    /**
     * Inspect an order item to determine its sourcing characteristics.
     *
     * @return array{
     *     is_imported: bool,
     *     provider: string,
     *     provider_account_id: int|null,
     *     supplier_store_id: string|null,
     *     supplier_store_name: string|null,
     *     supplier_product_id: string,
     *     supplier_sku_id: string,
     *     unit_cost: float,
     *     currency: string,
     *     metadata_status: string,
     *     exception_reason: string|null,
     *     source_snapshot: array
     * }
     */
    public function classifyOrderItem(OrderItem $item): array
    {
        $productId = (int) $item->product_id;
        $product = ProductProxy::modelClass()::find($productId);
        $parentProductId = $product?->parent_id ?? $productId;

        // Resolve the actual variant the customer selected
        $selectedVariantId = null;
        if (! empty($item->additional['selected_configurable_option'])) {
            $selectedVariantId = (int) $item->additional['selected_configurable_option'];
        }
        $effectiveVariantId = $selectedVariantId ?? ($product?->parent_id ? $productId : null);
        $effectiveVariantProduct = $effectiveVariantId ? ProductProxy::modelClass()::find($effectiveVariantId) : null;

        // 1. Check AliExpressProductImport record
        $import = AliExpressProductImport::where('product_id', $parentProductId)
            ->where('status', 'success')
            ->first();

        // 2. Check HigestSourceOffer record
        $offer = HigestSourceOffer::where('variant_id', $productId)
            ->where('source_provider', 'aliexpress')
            ->first();

        if (! $offer && $parentProductId !== $productId) {
            $offer = HigestSourceOffer::where('product_id', $parentProductId)
                ->where('source_provider', 'aliexpress')
                ->first();
        }

        $isImported = ($import !== null || $offer !== null);

        if (! $isImported) {
            return [
                'is_imported' => false,
                'provider' => 'internal',
                'provider_account_id' => null,
                'supplier_store_id' => null,
                'supplier_store_name' => null,
                'supplier_product_id' => '',
                'supplier_sku_id' => '',
                'unit_cost' => (float) ($product?->cost ?? 0.0),
                'currency' => 'USD',
                'metadata_status' => 'valid',
                'exception_reason' => null,
                'source_snapshot' => [
                    'source_type' => 'internal_catalog',
                    'sku' => $item->sku,
                    'name' => $item->name,
                ],
            ];
        }

        $supplierProductId = (string) ($import?->aliexpress_product_id ?? $offer?->source_sku_id ?? 'ae_prod_'.$parentProductId);

        $payload = $import?->payload_snapshot ?? [];

        // Resolve numeric AliExpress SKU ID from ExternalVariantProjection or payload_snapshot variants
        $externalSkuId = null;
        if ($effectiveVariantId) {
            $projection = ExternalVariantProjection::where('variant_product_id', $effectiveVariantId)
                ->where('provider', 'aliexpress')
                ->first();
            $externalSkuId = $projection?->external_sku_id;

            // Fallback: Resolve directly from import payload snapshot variants if projection is missing
            if (empty($externalSkuId) && ! empty($payload['variants'])) {
                $normalizeAttr = static function (string $text): string {
                    $text = preg_replace('/[\x{00A0}\x{200B}\s]+/u', ' ', $text);
                    $text = preg_replace('/[+\-\/_:,\(\)\[\]]/u', ' ', $text);
                    $text = preg_replace('/\s+/', ' ', trim($text));

                    return mb_strtolower($text, 'UTF-8');
                };

                $itemAttributes = [];
                if (! empty($item->additional['attributes']) && is_array($item->additional['attributes'])) {
                    foreach ($item->additional['attributes'] as $attr) {
                        if (! empty($attr['option_label'])) {
                            $itemAttributes[] = $normalizeAttr((string) $attr['option_label']);
                        }
                    }
                }

                if (empty($itemAttributes) && $effectiveVariantProduct) {
                    $itemAttributes = DB::table('product_attribute_values')
                        ->join('attribute_options', 'product_attribute_values.integer_value', '=', 'attribute_options.id')
                        ->join('attribute_option_translations', 'attribute_options.id', '=', 'attribute_option_translations.attribute_option_id')
                        ->where('product_attribute_values.product_id', $effectiveVariantId)
                        ->pluck('attribute_option_translations.label')
                        ->map(fn ($l) => $normalizeAttr((string) $l))
                        ->unique()
                        ->values()
                        ->all();
                }

                $itemAttributes = array_values(array_unique(array_filter($itemAttributes)));

                if (! empty($itemAttributes)) {
                    $bestMatchSkuId = null;
                    $bestMatchScore = 0;

                    foreach ($payload['variants'] as $v) {
                        $vSkuId = (string) ($v['sku_id'] ?? $v['skuId'] ?? '');
                        if ($vSkuId === '') {
                            continue;
                        }

                        $opts = array_map(
                            fn ($opt) => $normalizeAttr((string) $opt),
                            array_values($v['options_by_axis'] ?? [])
                        );

                        $matchedCount = 0;
                        foreach ($itemAttributes as $needle) {
                            if (in_array($needle, $opts, true)) {
                                $matchedCount++;
                            }
                        }

                        if ($matchedCount === count($itemAttributes)) {
                            $externalSkuId = $vSkuId;
                            break;
                        }

                        if ($matchedCount > $bestMatchScore) {
                            $bestMatchScore = $matchedCount;
                            $bestMatchSkuId = $vSkuId;
                        }
                    }

                    if (empty($externalSkuId) && $bestMatchSkuId !== null) {
                        $externalSkuId = $bestMatchSkuId;
                    }
                }

                if (empty($externalSkuId)) {
                    $variantSku = (string) ($effectiveVariantProduct?->sku ?? '');
                    foreach ($payload['variants'] as $idx => $v) {
                        $vSkuId = (string) ($v['sku_id'] ?? '');
                        if (! empty($vSkuId) && (str_contains($variantSku, (string) ($idx + 1)) || ($effectiveVariantProduct && (float) $v['price'] === (float) $effectiveVariantProduct->cost))) {
                            $externalSkuId = $vSkuId;
                            break;
                        }
                    }
                }
            }
        }

        // Priority: numeric projection SKU > offer source_sku > order additional > item sku
        $supplierSkuId = (string) ($externalSkuId ?? $offer?->source_sku_id ?? $item->additional['supplier_sku_id'] ?? $item->sku ?? 'ae_sku_'.$productId);
        $payloadStoreId = ! empty($payload['store_info']['store_id'])
            ? (string) $payload['store_info']['store_id']
            : (! empty($payload['ae_store_info']['store_id'])
                ? (string) $payload['ae_store_info']['store_id']
                : (! empty($payload['store_id'])
                    ? (string) $payload['store_id']
                    : (! empty($payload['seller_info']['store_id'])
                        ? (string) $payload['seller_info']['store_id']
                        : null)));

        $payloadStoreName = ! empty($payload['store_info']['store_name'])
            ? (string) $payload['store_info']['store_name']
            : (! empty($payload['ae_store_info']['store_name'])
                ? (string) $payload['ae_store_info']['store_name']
                : (! empty($payload['store_name'])
                    ? (string) $payload['store_name']
                    : (! empty($payload['seller_info']['store_name'])
                        ? (string) $payload['seller_info']['store_name']
                        : null)));

        $additionalStoreId = ! empty($item->additional['supplier_store_id']) ? (string) $item->additional['supplier_store_id'] : null;
        $additionalStoreName = ! empty($item->additional['supplier_store_name']) ? (string) $item->additional['supplier_store_name'] : null;

        // Resolve store provenance and detect conflict or missing metadata
        $supplierStoreId = null;
        $supplierStoreName = null;
        $provenanceSource = null;
        $metadataStatus = 'valid';
        $exceptionReason = null;

        if ($payloadStoreId !== null && $additionalStoreId !== null && $payloadStoreId !== $additionalStoreId) {
            $metadataStatus = 'conflicting_metadata';
            $exceptionReason = 'CONFLICTING_SUPPLIER_METADATA';
            $supplierStoreId = null;
            $supplierStoreName = null;
            $provenanceSource = 'conflicting';
        } elseif ($payloadStoreId !== null) {
            $supplierStoreId = $payloadStoreId;
            $supplierStoreName = $payloadStoreName ?: 'Store #'.$payloadStoreId;
            $provenanceSource = 'import_payload_snapshot';
        } elseif ($additionalStoreId !== null) {
            $supplierStoreId = $additionalStoreId;
            $supplierStoreName = $additionalStoreName ?: 'Store #'.$additionalStoreId;
            $provenanceSource = 'order_item_additional';
        } else {
            $metadataStatus = 'missing_store';
            $exceptionReason = 'MISSING_SUPPLIER_STORE_METADATA';
            $supplierStoreId = null;
            $supplierStoreName = null;
            $provenanceSource = 'missing';
        }

        $unitCost = (float) ($offer?->acquisition_cost ?? $item->additional['supplier_unit_cost'] ?? $effectiveVariantProduct?->cost ?? $product?->cost ?? 10.0);
        $currency = strtoupper((string) ($offer?->source_currency ?? $import?->shipping_currency ?? 'USD'));

        return [
            'is_imported' => true,
            'provider' => 'aliexpress',
            'provider_account_id' => $payload['provider_account_id'] ?? null,
            'supplier_store_id' => $supplierStoreId,
            'supplier_store_name' => $supplierStoreName,
            'supplier_product_id' => $supplierProductId,
            'supplier_sku_id' => $supplierSkuId,
            'external_sku_id' => $externalSkuId,
            'variant_product_id' => $effectiveVariantId,
            'unit_cost' => $unitCost,
            'currency' => $currency,
            'metadata_status' => $metadataStatus,
            'exception_reason' => $exceptionReason,
            'source_snapshot' => [
                'import_id' => $import?->id,
                'offer_id' => $offer?->id,
                'aliexpress_product_id' => $supplierProductId,
                'supplier_sku_id' => $supplierSkuId,
                'external_sku_id' => $externalSkuId,
                'variant_product_id' => $effectiveVariantId,
                'supplier_store_id' => $supplierStoreId,
                'supplier_store_name' => $supplierStoreName,
                'store_provenance' => [
                    'source' => $provenanceSource,
                    'payload_store_id' => $payloadStoreId,
                    'additional_store_id' => $additionalStoreId,
                    'resolved_store_id' => $supplierStoreId,
                ],
                'metadata_status' => $metadataStatus,
                'exception_reason' => $exceptionReason,
                'unit_cost' => $unitCost,
                'currency' => $currency,
                'imported_at' => $import?->created_at?->toIso8601String(),
            ],
        ];
    }
}
