<x-admin::layouts>
    <x-slot:title>
        {{ trans('procurement::app.batches.batch-details', ['number' => $batch->batch_number]) }}
    </x-slot>

    <div class="flex flex-col gap-6">
        {{-- Header Section --}}
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div class="flex flex-col">
                <div class="flex items-center gap-2 text-sm text-gray-500">
                    <a href="{{ route('admin.procurement.batches.index') }}" class="hover:text-blue-600">
                        {{ trans('procurement::app.batches.title') }}
                    </a>
                    <span>/</span>
                    <span class="text-gray-800 dark:text-white font-medium">{{ $batch->batch_number }}</span>
                </div>
                <h1 class="text-2xl font-bold text-gray-800 dark:text-white mt-1">
                    {{ $batch->batch_number }}
                </h1>
            </div>

            <div class="flex items-center gap-3">
                @if (in_array($batch->state, ['ready_for_review', 'exception']) && bouncer()->hasPermission('dropshipping.procurement_v2.batch_approve'))
                    <form action="{{ route('admin.procurement.batches.approve', $batch->id) }}" method="POST" class="inline" onsubmit="return startProcProgress(this, 'approve', {{ max(1, $batch->demands->count()) }});">
                        @csrf
                        <button type="submit" class="primary-button bg-emerald-600 hover:bg-emerald-700">
                            {{ trans('procurement::app.batches.approve') }}
                        </button>
                    </form>
                @endif

                @if (in_array($batch->state, ['approved', 'partially_submitted', 'exception', 'ready_for_review']) && bouncer()->hasPermission('dropshipping.procurement_v2.submit'))
                    <form action="{{ route('admin.procurement.batches.submit', $batch->id) }}" method="POST" class="inline" onsubmit="return startProcProgress(this, 'submit', {{ max(1, $batch->demands->count()) }});">
                        @csrf
                        <button type="submit" class="primary-button bg-blue-600 hover:bg-blue-700">
                            {{ trans('procurement::app.batches.submit-to-aliexpress') }}
                        </button>
                    </form>
                @endif

                @if (in_array($batch->state, ['ready_for_review', 'approved', 'exception']) && bouncer()->hasPermission('dropshipping.procurement_v2.batch_approve'))
                    <form action="{{ route('admin.procurement.batches.reject', $batch->id) }}" method="POST" class="inline" data-confirm-title="إلغاء الدفعة وإعادتها للتجميع" data-confirm-message="هل أنت متأكد من إلغاء الدفعة وإعادة كافة الطلبات إلى مرحلة احتياجات الشراء والتجميع؟" data-confirm-btn="تأكيد الإلغاء والإعادة" onsubmit="return openProcConfirmModal(event, this);">
                        @csrf
                        <input type="hidden" name="reason" value="إلغاء وإعادة لمرحلة التجميع بواسطة المشرف">
                        <button type="submit" class="secondary-button text-rose-600 border-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 flex items-center gap-1.5 font-semibold">
                            <span>↩️</span>
                            <span>إعادة كامل الدفعة إلى مرحلة التجميع</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @php
            $hasVarianceSpo = $batch->supplierOrders->contains('state', 'cost_variance_review');
            $lastHaltLog = \Webkul\Procurement\Models\ProcurementAuditLog::where('auditable_type', \Webkul\Procurement\Models\ProcurementBatch::class)
                ->where('auditable_id', $batch->id)
                ->whereIn('action', ['batch_preflight_halted', 'batch_submission_failed'])
                ->latest('id')
                ->first();
            $reasons = $lastHaltLog?->details['reasons'] ?? [];
            $spoIds = $batch->supplierOrders->pluck('id')->all();
            if (! empty($spoIds)) {
                $latestFailedEpo = \Webkul\Procurement\Models\ExternalPlatformOrder::whereIn('supplier_purchase_order_id', $spoIds)
                    ->where('normalized_status', \Webkul\Procurement\Models\ExternalPlatformOrder::STATUS_SUBMISSION_FAILED)
                    ->latest('id')
                    ->first();
                if ($latestFailedEpo && (! empty($latestFailedEpo->failure_message) || ! empty($latestFailedEpo->failure_code))) {
                    $epoReason = trim((string) ($latestFailedEpo->failure_message ?: $latestFailedEpo->failure_code));
                    if (! in_array($epoReason, $reasons, true)) {
                        array_unshift($reasons, $epoReason);
                    }
                }
            }
            if (! empty($batch->rejection_reason) && ! in_array($batch->rejection_reason, $reasons, true)) {
                array_unshift($reasons, $batch->rejection_reason);
            }
            $reasons = array_map(function ($r) {
                $r = (string) $r;
                if (preg_match('/No live shipping options available specifically for SKU ID\s+([A-Za-z0-9_-]+)\s+to\s+([A-Z]{2})/i', $r, $m)) {
                    return "لا تتوفر حالياً خيارات شحن مباشرة من علي إكسبرس للمتغير ({$m[1]}) إلى ({$m[2]}). يرجى تقليل الكمية أو إزالة هذا المنتج من الدفعة ثم إعادة المحاولة.";
                }
                if (str_contains($r, 'DELIVERY_RATE_LIMIT_FOR_SINGLE_PRODUCT')) {
                    return 'تهدئة مؤقتة من علي إكسبرس (508) — اضغط إعادة المحاولة؛ الأصناف التي اجتازت الفحص محفوظة ولن يُعاد فحصها خلال آخر 10 دقائق.';
                }
                if (str_contains($r, 'BLACKLIST_BUYER_IN_LIST')) {
                    return 'حظر هذا المتجر حساب المشتري على علي إكسبرس (BLACKLIST_BUYER_IN_LIST). يرجى إزالة منتجات هذا المتجر من الدفعة أو استبدالها من مورد آخر.';
                }
                if (str_contains($r, 'PROMOTION-QUANTITY-LIMIT')) {
                    return 'أحد المنتجات ذات الكمية الأكبر من (1) عليه عرض ترويجي يقيّد الكمية المسموحة في علي إكسبرس (PROMOTION-QUANTITY-LIMIT). لم يحدد علي إكسبرس رقم المنتج داخل الرد، لذلك تم تمييز جميع الأصناف ذات الكمية (> 1) أدناه مع زر (إزالة المنتج).';
                }

                return $r;
            }, $reasons);
            $allReasonsText = implode("\n", $reasons);
            $isPromoQtyLimit = str_contains($allReasonsText, 'PROMOTION-QUANTITY-LIMIT');
            $isTransient508Only = ! empty($reasons)
                && collect($reasons)->every(fn ($msg) => str_contains($msg, '(508)') || str_contains($msg, 'DELIVERY_RATE_LIMIT_FOR_SINGLE_PRODUCT'));
        @endphp

        @if ($batch->state === 'exception' || ! empty($batch->rejection_reason))
            <div class="rounded-xl p-5 shadow-sm flex flex-col gap-3 border {{ $isTransient508Only ? 'bg-amber-50 dark:bg-amber-950/30 border-amber-300 dark:border-amber-700' : 'bg-rose-50 dark:bg-rose-950/40 border-rose-300 dark:border-rose-700' }}">
                <div class="flex items-start gap-3">
                    <span class="text-2xl">{{ $isTransient508Only ? '⏳' : '🛑' }}</span>
                    <div class="flex-1">
                        <h3 class="text-base font-bold {{ $isTransient508Only ? 'text-amber-900 dark:text-amber-200' : 'text-rose-900 dark:text-rose-200' }}">
                            {{ $isTransient508Only ? 'توقف مؤقت بسبب تهدئة علي إكسبرس (الأصناف سليمة)' : 'تعذر إرسال الدفعة لوجود تعثر في الفحص المسبق (تم إيقاف الإرسال بالكامل لحماية الطلب)' }}
                        </h3>
                        @if (! empty($reasons))
                            <ul class="text-sm {{ $isTransient508Only ? 'text-amber-800 dark:text-amber-300' : 'text-rose-700 dark:text-rose-300' }} mt-2 list-disc list-inside space-y-1 font-medium">
                                @foreach ($reasons as $reason)
                                    <li>{{ $reason }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($isTransient508Only)
                            <p class="text-xs text-amber-700 dark:text-amber-400 mt-2">
                                💡 لا تقم بإزالة أي منتج — فقط أعد النقر على <strong>(اعتماد الدفعة)</strong> أو <strong>(إرسال إلى علي إكسبرس)</strong>، ولن يُعاد فحص الأصناف التي اجتازت الفحص بالفعل.
                            </p>
                        @else
                            <p class="text-xs text-rose-600 dark:text-rose-400 mt-2">
                                💡 يمكنك النقر على زر <strong>(إزالة المنتج)</strong> بجانب الصنف المتعثر في الجدول أدناه لإعادته إلى احتياجات الشراء، ثم اعتماد وإرسال باقي الدفعة فوراً.
                            </p>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        {{-- Batch Information Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4 shadow-sm">
                <span class="text-xs font-semibold text-gray-500 uppercase">{{ trans('procurement::app.datagrid.state') }}</span>
                <div class="mt-2">
                    @php
                        $badgeClasses = match($batch->state) {
                            'approved' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300',
                            'partially_submitted' => 'bg-amber-100 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-300 dark:border-amber-700',
                            'awaiting_manual_payment' => 'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-300',
                            'cost_variance_review' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/30 dark:text-rose-300',
                            'completed' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300',
                            'exception' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/30 dark:text-rose-300',
                            default => 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
                        };
                    @endphp
                    <span class="inline-flex items-center px-2.5 py-1 rounded text-xs font-semibold {{ $badgeClasses }}">
                        {{ trans("procurement::app.states.{$batch->state}") ?: $batch->state }}
                    </span>
                </div>
            </div>
            <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4 shadow-sm">
                <span class="text-xs font-semibold text-gray-500 uppercase">{{ trans('procurement::app.batches.stores-count') }}</span>
                <div class="text-xl font-bold text-gray-900 dark:text-white mt-2">{{ $batch->supplierOrders->count() }}</div>
            </div>
            <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4 shadow-sm">
                <span class="text-xs font-semibold text-gray-500 uppercase">{{ trans('procurement::app.batches.demands-count') }}</span>
                <div class="text-xl font-bold text-gray-900 dark:text-white mt-2">{{ $batch->demands->count() }}</div>
            </div>
            @if (bouncer()->hasPermission('dropshipping.procurement_v2.cost_view'))
                <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4 shadow-sm">
                    <span class="text-xs font-semibold text-gray-500 uppercase">{{ trans('procurement::app.datagrid.expected-cost') }}</span>
                    <div class="text-xl font-bold text-emerald-600 dark:text-emerald-400 mt-2">${{ number_format((float) $batch->expected_total_cost, 2) }}</div>
                </div>
            @endif
        </div>

        {{-- Supplier Purchase Orders Section --}}
        <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl overflow-hidden shadow-sm">
            <div class="p-4 border-b border-gray-200 dark:border-gray-800 bg-gray-50 dark:bg-gray-800/50 flex justify-between items-center">
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                    @if ($batch->supplierOrders->count() === 1 && $batch->supplierOrders->first()->supplier_store_id === 'consolidated')
                        أمر التوريد الموحد للدفعة (Consolidated Purchase Order)
                    @else
                        {{ trans('procurement::app.batches.split-supplier-pos') }} ({{ $batch->supplierOrders->count() }})
                    @endif
                </h2>
            </div>

            <div class="divide-y divide-gray-200 dark:divide-gray-800">
                @foreach ($batch->supplierOrders as $spo)
                    <div class="p-5 flex flex-col gap-4">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div class="flex items-center gap-3">
                                <a href="{{ route('admin.procurement.supplier_orders.view', $spo->id) }}" class="text-base font-bold text-blue-600 hover:underline">
                                    {{ $spo->purchase_order_number }}
                                </a>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">
                                    {{ $spo->supplier_store_name ?: ($spo->supplier_store_id ?: 'AliExpress Store') }}
                                </span>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ in_array($spo->state, ['submitted', 'ready_to_submit']) ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300' : ($spo->state === 'draft' ? 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300') }}">
                                    {{ trans("procurement::app.states.{$spo->state}") ?: $spo->state }}
                                </span>
                                @php
                                    $hasLiveAliExpressOrder = $spo->platformOrders()
                                        ->whereNotNull('external_order_id')
                                        ->where('external_order_id', '!=', '')
                                        ->where('normalized_status', '!=', \Webkul\Procurement\Models\ExternalPlatformOrder::STATUS_SUBMISSION_FAILED)
                                        ->exists();
                                @endphp

                                @if (in_array($spo->state, ['draft', 'ready_to_submit', 'supplier_exception', 'cost_variance_review']) && in_array($batch->state, ['approved', 'partially_submitted', 'exception']) && bouncer()->hasPermission('dropshipping.procurement_v2.submit'))
                                    <form action="{{ route('admin.procurement.supplier_orders.submit', $spo->id) }}" method="POST" class="inline" onsubmit="return startProcProgress(this, 'submit', {{ max(1, $spo->items->count()) }});">
                                        @csrf
                                        <button type="submit" class="primary-button text-xs py-1 px-3 bg-blue-600 hover:bg-blue-700">
                                            {{ trans('procurement::app.batches.submit-to-aliexpress') }}
                                        </button>
                                    </form>
                                @endif

                                @if (! $hasLiveAliExpressOrder && in_array($batch->state, ['ready_for_review', 'approved', 'partially_submitted', 'exception']) && bouncer()->hasPermission('dropshipping.procurement_v2.batch_approve'))
                                    <form action="{{ route('admin.procurement.batches.remove_supplier_order', ['batch' => $batch->id, 'spo' => $spo->id]) }}" method="POST" class="inline" data-confirm-title="إزالة أمر المورد" data-confirm-message="هل أنت متأكد من إزالة أمر هذا المورد وإعادة طلباته إلى مرحلة التجميع (احتياجات الشراء)؟" data-confirm-btn="نعم، إزالة الأمر" onsubmit="return openProcConfirmModal(event, this);">
                                        @csrf
                                        <button type="submit" class="text-xs text-rose-700 dark:text-rose-300 hover:text-rose-900 dark:hover:text-rose-100 font-semibold border border-rose-300 dark:border-rose-800 bg-rose-50/70 hover:bg-rose-100 dark:bg-rose-950/40 px-2.5 py-1 rounded-lg transition-all flex items-center gap-1 shadow-sm" title="إزالة هذا المورد وفك ارتباط منتجاته وإعادتها فوراً إلى شاشة احتياجات الشراء">
                                            <span>↩️</span>
                                            <span>إزالة وإعادة لاحتياجات الشراء</span>
                                        </button>
                                    </form>
                                @endif
                                @if (bouncer()->hasPermission('dropshipping.procurement_v2.cost_view'))
                                    <div class="flex items-center gap-2">
                                        @if ((float) $spo->expected_shipping_total > 0)
                                            <span class="text-xs text-amber-700 bg-amber-50 dark:bg-amber-950/30 px-2 py-0.5 rounded border border-amber-200 dark:border-amber-800 font-mono">
                                                شحن: +${{ number_format((float) $spo->expected_shipping_total, 2) }}
                                            </span>
                                        @endif
                                        <span class="font-bold text-gray-900 dark:text-white text-sm font-mono">
                                            ${{ number_format((float) $spo->expected_total, 2) }}
                                        </span>
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- PO Items Table --}}
                        <div class="overflow-x-auto">
                            <table class="w-full text-xs ltr:text-left rtl:text-right text-gray-600 dark:text-gray-400 bg-gray-50 dark:bg-gray-800/30 rounded-lg">
                                <thead class="text-gray-700 dark:text-gray-300 uppercase bg-gray-100 dark:bg-gray-800">
                                    <tr>
                                        <th class="p-2.5 ltr:text-left rtl:text-right">{{ trans('procurement::app.supplier_orders.sku-product') }}</th>
                                        <th class="p-2.5 text-center">{{ trans('procurement::app.batches.qty-ordered') }}</th>
                                        <th class="p-2.5 text-center">{{ trans('procurement::app.batches.allocated-demands') }}</th>
                                        @if (bouncer()->hasPermission('dropshipping.procurement_v2.cost_view'))
                                            <th class="p-2.5 ltr:text-right rtl:text-left">{{ trans('procurement::app.batches.unit-cost') }}</th>
                                            <th class="p-2.5 ltr:text-right rtl:text-left">{{ trans('procurement::app.datagrid.shipping-fee') }}</th>
                                            <th class="p-2.5 ltr:text-right rtl:text-left">{{ trans('procurement::app.datagrid.total-cost-with-shipping') }}</th>
                                        @endif
                                        @if (! $hasLiveAliExpressOrder && in_array($batch->state, ['ready_for_review', 'approved', 'partially_submitted', 'exception']) && bouncer()->hasPermission('dropshipping.procurement_v2.batch_approve'))
                                            <th class="p-2.5 text-center">إجراء</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                    @foreach ($spo->items as $item)
                                        @php
                                            $import = \App\Models\AliExpressProductImport::where('aliexpress_product_id', $item->supplier_product_id)
                                                ->orWhere('product_id', $item->product_id)
                                                ->latest('id')
                                                ->first();

                                            $isChoice = $import && (
                                                $import->isChoice() 
                                                || stripos((string) $import->shipping_company, 'selection') !== false 
                                                || stripos((string) $import->shipping_company, 'choice') !== false 
                                                || (float) ($import->base_shipping_cost ?? 0) == 0
                                            );
                                            $shippingFee = ($isChoice || ! $import) ? 0.0 : (float) ($import->base_shipping_cost ?? 0.0);
                                            $itemCost = (float) ($item->qty_ordered * $item->expected_unit_cost);
                                            $itemGrandTotal = $itemCost + $shippingFee;

                                            $itemHasProblem = false;
                                            $itemProblemReason = null;
                                            if (! empty($allReasonsText)) {
                                                $skuMatch = ! empty($item->supplier_sku_id) && str_contains($allReasonsText, (string) $item->supplier_sku_id);
                                                $prodMatch = ! empty($item->supplier_product_id) && str_contains($allReasonsText, (string) $item->supplier_product_id) && str_contains($allReasonsText, 'DELIVERY_NOT_AVAILABLE');
                                                if ($skuMatch || $prodMatch) {
                                                    $itemHasProblem = true;
                                                    foreach ($reasons as $r) {
                                                        if ((! empty($item->supplier_sku_id) && str_contains($r, (string) $item->supplier_sku_id)) || (! empty($item->supplier_product_id) && str_contains($r, (string) $item->supplier_product_id))) {
                                                            $itemProblemReason = $r;
                                                            break;
                                                        }
                                                    }
                                                } elseif ($isPromoQtyLimit && (int) $item->qty_ordered > 1) {
                                                    $itemHasProblem = true;
                                                    $itemProblemReason = 'كمية أكبر من (1) — قد يكون هذا الصنف مقيّداً بعرض ترويجي لدى علي إكسبرس (PROMOTION-QUANTITY-LIMIT). يمكنك إزالته مؤقتاً لتمرير باقي الدفعة.';
                                                }
                                            }
                                        @endphp
                                        <tr style="{{ $itemHasProblem ? 'background-color: #fff1f2;' : '' }}">
                                            <td class="p-2.5">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <span class="font-semibold text-gray-900 dark:text-white">{{ $item->product?->name ?: $item->supplier_product_id }}</span>
                                                    @if ($isChoice)
                                                        <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-300 border border-amber-300 dark:border-amber-700 shadow-sm" title="منتج Choice - شحن مجاني">Choice</span>
                                                    @endif
                                                    @if ($itemHasProblem)
                                                        <span
                                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold"
                                                            style="background-color: #ffe4e6; color: #9f1239; border: 1px solid #fda4af;"
                                                        >
                                                            ⚠️ سبب تعثر الإرسال
                                                        </span>
                                                    @endif
                                                </div>
                                                <div class="font-mono text-gray-500">{{ $item->supplier_sku_id }}</div>
                                                @if ($itemHasProblem && $itemProblemReason)
                                                    <div
                                                        class="mt-1.5 rounded-lg px-2.5 py-1.5 text-[11px] font-semibold leading-relaxed"
                                                        style="background-color: #ffe4e6; color: #881337; border: 1px solid #fda4af;"
                                                    >
                                                        {{ $itemProblemReason }}
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="p-2.5 text-center font-bold">{{ $item->qty_ordered }}</td>
                                            <td class="p-2.5 text-center">
                                                @foreach ($item->allocations as $alloc)
                                                    <span class="inline-block bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 px-1.5 py-0.5 rounded text-[11px] font-mono mr-1 mb-1">
                                                        {{ trans('procurement::app.datagrid.demand-id') }}: #{{ $alloc->procurement_demand_id }} ({{ $alloc->qty_allocated }})
                                                    </span>
                                                @endforeach
                                            </td>
                                            @if (bouncer()->hasPermission('dropshipping.procurement_v2.cost_view'))
                                                <td class="p-2.5 ltr:text-right rtl:text-left font-mono">${{ number_format((float) $item->expected_unit_cost, 2) }}</td>
                                                <td class="p-2.5 ltr:text-right rtl:text-left">
                                                    @if ($isChoice)
                                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[11px] font-semibold bg-amber-100 text-amber-800 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800">
                                                            Choice
                                                        </span>
                                                        <span class="text-xs text-gray-500 font-mono ml-1">$0.00</span>
                                                    @elseif ($shippingFee > 0)
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/30 dark:text-amber-300 dark:border-amber-800 font-mono">
                                                            +${{ number_format($shippingFee, 2) }}
                                                        </span>
                                                        @if (! empty($import?->shipping_company))
                                                            <span class="text-[10px] text-gray-400 block mt-0.5 truncate max-w-[120px]">{{ $import->shipping_company }}</span>
                                                        @endif
                                                    @else
                                                        <span class="text-xs text-gray-400 font-mono">$0.00</span>
                                                    @endif
                                                </td>
                                                <td class="p-2.5 ltr:text-right rtl:text-left font-bold text-gray-900 dark:text-white font-mono">
                                                    ${{ number_format($itemGrandTotal, 2) }}
                                                </td>
                                            @endif
                                            @if (! $hasLiveAliExpressOrder && in_array($batch->state, ['ready_for_review', 'approved', 'partially_submitted', 'exception']) && bouncer()->hasPermission('dropshipping.procurement_v2.batch_approve'))
                                                <td class="p-2.5 text-center whitespace-nowrap">
                                                    @if ($itemHasProblem)
                                                        <form action="{{ route('admin.procurement.batches.remove_item', ['batch' => $batch->id, 'item' => $item->id]) }}" method="POST" class="inline" data-confirm-title="إزالة المنتج المتعثر" data-confirm-message="هل أنت متأكد من إزالة هذا المنتج المتعثر وإعادته إلى احتياجات الشراء؟" data-confirm-btn="نعم، إزالة المنتج" onsubmit="return openProcConfirmModal(event, this);">
                                                            @csrf
                                                            <button
                                                                type="submit"
                                                                class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-[11px] font-bold transition-all shadow-sm"
                                                                style="background-color: #dc2626; color: #ffffff; border: 1px solid #b91c1c; cursor: pointer;"
                                                                title="إزالة هذا المنتج فقط وإعادته إلى احتياجات الشراء"
                                                            >
                                                                <span>إزالة المنتج</span>
                                                            </button>
                                                        </form>
                                                    @else
                                                        <span class="text-xs text-gray-400">—</span>
                                                    @endif
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                                @if (bouncer()->hasPermission('dropshipping.procurement_v2.cost_view') && $spo->items->count() > 1)
                                    <tfoot class="bg-gray-100/70 dark:bg-gray-800/60 border-t border-gray-200 dark:border-gray-700 font-semibold text-gray-800 dark:text-gray-200">
                                        <tr>
                                            <td colspan="3" class="p-2.5 text-right font-bold">الإجمالي:</td>
                                            <td class="p-2.5 ltr:text-right rtl:text-left font-mono">${{ number_format((float) ($spo->expected_items_total ?: $spo->items->sum(fn($i) => $i->qty_ordered * $i->expected_unit_cost)), 2) }}</td>
                                            <td class="p-2.5 ltr:text-right rtl:text-left">
                                                @if ((float) $spo->expected_shipping_total > 0)
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/30 dark:text-amber-300 dark:border-amber-800 font-mono">
                                                        +${{ number_format((float) $spo->expected_shipping_total, 2) }}
                                                    </span>
                                                @else
                                                    <span class="text-xs text-gray-500 font-mono">$0.00</span>
                                                @endif
                                            </td>
                                            <td class="p-2.5 ltr:text-right rtl:text-left font-bold text-sm text-emerald-600 dark:text-emerald-400 font-mono">
                                                ${{ number_format((float) $spo->expected_total, 2) }}
                                            </td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Custom System Confirmation Modal --}}
    <div
        id="proc-confirm-modal"
        dir="rtl"
        style="display: none; position: fixed; inset: 0; z-index: 99999; background-color: rgba(15, 23, 42, 0.55); align-items: center; justify-content: center; padding: 16px;"
        onclick="if (event.target === this) closeProcConfirmModal();"
    >
        <div style="width: 100%; max-width: 420px; background-color: #ffffff; border-radius: 14px; box-shadow: 0 20px 50px rgba(0,0,0,0.22); border: 1px solid #e5e7eb; overflow: hidden;">
            <div style="padding: 18px 20px; border-bottom: 1px solid #f3f4f6; display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                <h3 id="proc-confirm-title" style="margin: 0; font-size: 16px; font-weight: 700; color: #111827;">تأكيد الإجراء</h3>
                <button
                    type="button"
                    onclick="closeProcConfirmModal();"
                    style="background: transparent; border: none; font-size: 20px; line-height: 1; color: #6b7280; cursor: pointer; padding: 2px 6px;"
                    aria-label="إغلاق"
                >×</button>
            </div>

            <div style="padding: 20px;">
                <p id="proc-confirm-message" style="margin: 0; font-size: 14px; line-height: 1.7; color: #374151;"></p>
            </div>

            <div style="padding: 14px 20px; background-color: #f9fafb; border-top: 1px solid #f3f4f6; display: flex; justify-content: flex-end; gap: 10px;">
                <button
                    type="button"
                    onclick="closeProcConfirmModal();"
                    style="padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; background-color: #ffffff; color: #374151; border: 1px solid #d1d5db; cursor: pointer;"
                >إلغاء</button>

                <button
                    type="button"
                    id="proc-confirm-submit-btn"
                    onclick="submitProcConfirmModal();"
                    style="padding: 8px 18px; border-radius: 8px; font-size: 13px; font-weight: 700; background-color: #dc2626; color: #ffffff; border: 1px solid #b91c1c; cursor: pointer;"
                >تأكيد</button>
            </div>
        </div>
    </div>

    {{-- Blocking Progress Modal (Approve / Submit to AliExpress) --}}
    <div
        id="proc-progress-modal"
        dir="rtl"
        role="alertdialog"
        aria-modal="true"
        aria-live="assertive"
        style="display: none; position: fixed; inset: 0; z-index: 100000; background-color: rgba(15, 23, 42, 0.72); backdrop-filter: blur(3px); align-items: center; justify-content: center; padding: 16px; cursor: wait;"
    >
        <div style="width: 100%; max-width: 460px; background-color: #ffffff; border-radius: 16px; box-shadow: 0 25px 60px rgba(0,0,0,0.35); border: 1px solid #e5e7eb; padding: 28px 26px; text-align: center; cursor: default;">
            <div style="width: 54px; height: 54px; margin: 0 auto 14px; border-radius: 50%; border: 4px solid #e5e7eb; border-top-color: #1d4ed8; animation: procSpin 0.9s linear infinite;"></div>

            <h3 id="proc-progress-title" style="margin: 0 0 8px; font-size: 17px; font-weight: 800; color: #0f172a;">
                جاري تنفيذ العملية...
            </h3>

            <p id="proc-progress-step" style="margin: 0 0 18px; font-size: 13px; color: #475569; min-height: 20px;">
                جاري تجهيز الطلبات والتحقق من البيانات...
            </p>

            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px; font-size: 12px; font-weight: 700; color: #1e293b;">
                <span id="proc-progress-items-label">يرجى الانتظار...</span>
                <span style="display: flex; align-items: center; gap: 10px;">
                    <span id="proc-progress-elapsed" style="font-family: monospace; color: #64748b;">00:00</span>
                    <span id="proc-progress-percent" style="font-family: monospace; color: #1d4ed8;">5%</span>
                </span>
            </div>

            <div style="width: 100%; height: 12px; background-color: #e2e8f0; border-radius: 999px; overflow: hidden; margin-bottom: 18px;">
                <div
                    id="proc-progress-bar"
                    style="width: 5%; height: 100%; background: linear-gradient(90deg, #1d4ed8, #0ea5e9); border-radius: 999px; transition: width 0.5s ease;"
                ></div>
            </div>

            <div style="padding: 10px 12px; border-radius: 10px; background-color: #fffbeb; border: 1px solid #fcd34d; color: #92400e; font-size: 12px; font-weight: 600; line-height: 1.6;">
                ⚠️ يرجى عدم إغلاق الصفحة أو النقر على أي زر حتى تكتمل العملية وتُحدَّث الصفحة تلقائياً.
            </div>
        </div>
    </div>

    <style>
        @keyframes procSpin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
    </style>

    @pushOnce('scripts')
        <script>
            let __procPendingForm = null;
            let __procOperationRunning = false;
            let __procProgressTimer = null;

            window.startProcProgress = function (form, mode, itemsCount) {
                if (__procOperationRunning) {
                    return false;
                }
                __procOperationRunning = true;

                const isApprove = mode === 'approve';
                const totalItems = Math.max(1, parseInt(itemsCount || 1, 10));
                const estimatedMs = Math.max(12000, totalItems * 6000);

                document.getElementById('proc-progress-title').textContent = isApprove
                    ? 'جاري اعتماد الدفعة وفحص الأصناف...'
                    : 'جاري إرسال أمر الشراء إلى علي إكسبرس...';

                document.getElementById('proc-progress-items-label').textContent =
                    'عدد الأصناف قيد المعالجة: ' + totalItems;

                const steps = isApprove
                    ? [
                        'جاري فحص توفر المخزون لدى علي إكسبرس...',
                        'جاري التحقق من الأسعار وفروق التكلفة...',
                        'جاري فحص خيارات الشحن المباشر لكل صنف...',
                        'جاري حفظ نتائج الفحص واعتماد الدفعة...',
                    ]
                    : [
                        'جاري التحقق المسبق من خيارات الشحن...',
                        'جاري تجهيز بيانات العنوان الوطني والأصناف...',
                        'جاري إرسال الطلب إلى واجهة علي إكسبرس...',
                        'جاري استقبال أرقام الطلبات وحفظها في النظام...',
                    ];

                const bar = document.getElementById('proc-progress-bar');
                const pct = document.getElementById('proc-progress-percent');
                const elapsedEl = document.getElementById('proc-progress-elapsed');
                const stepEl = document.getElementById('proc-progress-step');
                const modal = document.getElementById('proc-progress-modal');

                bar.style.width = '6%';
                pct.textContent = '6%';
                if (elapsedEl) elapsedEl.textContent = '00:00';
                stepEl.textContent = steps[0];
                modal.style.display = 'flex';

                // Prevent accidental double clicks across all buttons on the page
                document.querySelectorAll('button, a').forEach(function (el) {
                    if (el.tagName === 'BUTTON') {
                        el.setAttribute('aria-disabled', 'true');
                        if (el.type === 'submit') {
                            el.style.pointerEvents = 'none';
                        }
                    }
                });

                const startTime = Date.now();
                if (__procProgressTimer) {
                    clearInterval(__procProgressTimer);
                }
                __procProgressTimer = setInterval(function () {
                    const elapsed = Date.now() - startTime;
                    const ratio = Math.min(1, elapsed / estimatedMs);
                    // Ease smoothly up to 94% until the server finishes and reloads
                    const eased = 1 - Math.pow(1 - ratio, 2);
                    const value = Math.min(94, Math.max(6, Math.round(6 + eased * 88)));
                    bar.style.width = value + '%';
                    pct.textContent = value + '%';

                    if (elapsedEl) {
                        const secs = Math.floor(elapsed / 1000);
                        const mm = String(Math.floor(secs / 60)).padStart(2, '0');
                        const ss = String(secs % 60).padStart(2, '0');
                        elapsedEl.textContent = mm + ':' + ss;
                    }

                    const stepIndex = Math.min(steps.length - 1, Math.floor((elapsed / estimatedMs) * steps.length));
                    stepEl.textContent = steps[stepIndex];
                }, 400);

                return true;
            };

            window.openProcConfirmModal = function (event, form) {
                if (__procOperationRunning) {
                    if (event) event.preventDefault();
                    return false;
                }

                if (form.dataset.confirmed === '1') {
                    return true;
                }

                if (event) {
                    event.preventDefault();
                }

                __procPendingForm = form;
                document.getElementById('proc-confirm-title').textContent = form.dataset.confirmTitle || 'تأكيد الإجراء';
                document.getElementById('proc-confirm-message').textContent = form.dataset.confirmMessage || 'هل أنت متأكد من متابعة هذا الإجراء؟';
                document.getElementById('proc-confirm-submit-btn').textContent = form.dataset.confirmBtn || 'تأكيد';

                const modal = document.getElementById('proc-confirm-modal');
                modal.style.display = 'flex';

                return false;
            };

            window.closeProcConfirmModal = function () {
                const modal = document.getElementById('proc-confirm-modal');
                if (modal) {
                    modal.style.display = 'none';
                }
                __procPendingForm = null;
            };

            window.submitProcConfirmModal = function () {
                if (!__procPendingForm) {
                    return;
                }
                const form = __procPendingForm;
                form.dataset.confirmed = '1';
                closeProcConfirmModal();
                form.submit();
            };

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && !__procOperationRunning) {
                    closeProcConfirmModal();
                }
            });

            // Reset modal if user navigates back via browser bfcache
            window.addEventListener('pageshow', function (event) {
                if (event.persisted) {
                    __procOperationRunning = false;
                    if (__procProgressTimer) clearInterval(__procProgressTimer);
                    const modal = document.getElementById('proc-progress-modal');
                    if (modal) modal.style.display = 'none';
                }
            });
        </script>
    @endPushOnce
</x-admin::layouts>
