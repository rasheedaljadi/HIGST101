<x-admin::layouts>
    <!-- Page Title -->
    <x-slot:title>
        عرض سعر رقم #{{ $quotation->quotation_number }}
    </x-slot>

    @php
        $statusConfig = [
            'draft'     => ['label' => 'مسودة مبدئية', 'class' => 'bg-gray-100 text-gray-800 border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700', 'style' => 'background:#f3f4f6; color:#1f2937; border-color:#e5e7eb;', 'icon' => 'icon-edit'],
            'sent'      => ['label' => 'تم الإرسال للعميل', 'class' => 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/40 dark:text-blue-300 dark:border-blue-900', 'style' => 'background:#eff6ff; color:#1d4ed8; border-color:#bfdbfe;', 'icon' => 'icon-mail'],
            'accepted'  => ['label' => 'عرض معتمد ومقبول', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900', 'style' => 'background:#ecfdf5; color:#047857; border-color:#a7f3d0;', 'icon' => 'icon-done'],
            'rejected'  => ['label' => 'عرض مرفوض', 'class' => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-900', 'style' => 'background:#fff1f2; color:#be123c; border-color:#fecdd3;', 'icon' => 'icon-cancel'],
            'expired'   => ['label' => 'منتهي الصلاحية', 'class' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-900', 'style' => 'background:#fffbeb; color:#b45309; border-color:#fde68a;', 'icon' => 'icon-clock'],
            'converted' => ['label' => 'تم تحويله لطلب مبيعات', 'class' => 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/40 dark:text-purple-300 dark:border-purple-900', 'style' => 'background:#faf5ff; color:#6b21a8; border-color:#e9d5ff;', 'icon' => 'icon-cart'],
        ];
        $currentStatus = $statusConfig[$quotation->status] ?? $statusConfig['draft'];

        $isExpired = $quotation->isExpired();
        $daysRemaining = null;
        if ($quotation->valid_until) {
            $daysRemaining = now()->startOfDay()->diffInDays($quotation->valid_until->startOfDay(), false);
        }
    @endphp

    <!-- Top Action & Navigation Bar Header Card -->
    <div class="mb-6 rounded-2xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-4">
            
            <!-- Left Info (Right / Start in RTL) -->
            <div class="flex flex-col gap-2 min-w-0">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-xl sm:text-2xl font-black text-gray-900 dark:text-white flex items-center gap-2 whitespace-nowrap">
                        <span>عرض سعر:</span>
                        <span dir="ltr" class="font-mono text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-950/60 px-2.5 py-1 rounded-xl border border-blue-200 dark:border-blue-800 select-all tracking-wider">
                            #{{ $quotation->quotation_number }}
                        </span>
                    </h1>
                    
                    <!-- Status Badge -->
                    <span 
                        style="{{ $currentStatus['style'] ?? '' }}"
                        class="inline-flex items-center gap-1.5 rounded-full border px-3.5 py-1 text-xs font-bold whitespace-nowrap shadow-sm {{ $currentStatus['class'] }}"
                    >
                        <span class="{{ $currentStatus['icon'] }} text-xs"></span>
                        {{ $currentStatus['label'] }}
                    </span>

                    <!-- Validity Badge -->
                    @if ($isExpired)
                        <span style="background:#fee2e2; color:#b91c1c; border-color:#fca5a5;" class="inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs font-bold whitespace-nowrap shadow-sm">
                            <span class="icon-clock text-xs"></span>
                            منتهي الصلاحية
                        </span>
                    @elseif ($daysRemaining !== null && $daysRemaining >= 0)
                        <span style="background:#d1fae5; color:#065f46; border-color:#6ee7b7;" class="inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs font-bold whitespace-nowrap shadow-sm">
                            <span class="icon-clock text-xs"></span>
                            صالح لمدة {{ $daysRemaining }} يوم
                        </span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-3 text-xs text-gray-500">
                    <span class="inline-flex items-center gap-1">
                        <span class="icon-calendar text-sm text-gray-400"></span>
                        تاريخ التحرير: <strong class="text-gray-700 dark:text-gray-300">{{ core()->formatDate($quotation->created_at, 'Y-m-d H:i') }}</strong>
                    </span>
                    @if ($quotation->valid_until)
                        <span class="text-gray-300 dark:text-gray-700">•</span>
                        <span class="inline-flex items-center gap-1">
                            <span class="icon-clock text-sm text-gray-400"></span>
                            تاريخ انتهاء الصلاحية: <strong class="text-gray-700 dark:text-gray-300">{{ core()->formatDate($quotation->valid_until, 'Y-m-d') }}</strong>
                        </span>
                    @endif
                    @if ($quotation->customer_name)
                        <span class="text-gray-300 dark:text-gray-700">•</span>
                        <span class="inline-flex items-center gap-1 font-semibold text-gray-700 dark:text-gray-300">
                            العميل: <span class="text-blue-600 dark:text-blue-400 font-bold">{{ $quotation->customer_name }}</span>
                        </span>
                    @endif
                </div>
            </div>

            <!-- Action CTAs (Left / End in RTL) -->
            <div class="flex flex-wrap items-center gap-2.5">
                <!-- Convert to Order Action (Only for Accepted quotations) -->
                @if ($quotation->status === 'accepted' && ! $quotation->order_id)
                    <a
                        href="{{ route('admin.sales.quotations.convert', $quotation->id) }}"
                        style="background: linear-gradient(135deg, #059669 0%, #0d9488 100%); color: #ffffff;"
                        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold text-white shadow-md transition-all hover:opacity-95 active:scale-95 whitespace-nowrap cursor-pointer"
                    >
                        <span class="icon-cart text-lg"></span>
                        <span>تحويل العرض لطلب مبيعات</span>
                    </a>
                @elseif ($quotation->order_id)
                    <a
                        href="{{ route('admin.sales.orders.view', $quotation->order_id) }}"
                        style="background: #7c3aed; color: #ffffff;"
                        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold text-white shadow-md transition-all hover:opacity-95 active:scale-95 whitespace-nowrap cursor-pointer"
                    >
                        <span class="icon-cart text-lg"></span>
                        <span>عرض الطلب المرتبط (#{{ $quotation->order_id }})</span>
                    </a>
                @endif

                <!-- Print PDF Button -->
                <a
                    href="{{ route('admin.sales.quotations.print', $quotation->id) }}"
                    target="_blank"
                    style="background: #2563eb; color: #ffffff;"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold text-white shadow-md transition-all hover:bg-blue-700 active:scale-95 whitespace-nowrap cursor-pointer"
                >
                    <span class="icon-printer text-lg"></span>
                    <span>طباعة / تصدير PDF</span>
                </a>

                <!-- Edit Button -->
                @if (bouncer()->hasPermission('sales.quotations.edit') && $quotation->status !== 'converted')
                    <a
                        href="{{ route('admin.sales.quotations.edit', $quotation->id) }}"
                        class="secondary-button inline-flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-sm font-semibold whitespace-nowrap"
                    >
                        <span class="icon-edit text-base"></span>
                        <span>تعديل العرض</span>
                    </a>
                @endif

                <!-- Back Button -->
                <a
                    href="{{ route('admin.sales.quotations.index') }}"
                    class="transparent-button inline-flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-sm font-medium whitespace-nowrap hover:bg-gray-100 dark:hover:bg-gray-800"
                >
                    <span>الرجوع للقائمة</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Quick Stat KPI Summary Row -->
    <div class="mb-6 grid grid-cols-4 gap-4 max-lg:grid-cols-2 max-sm:grid-cols-1">
        <!-- Stat 1: Grand Total -->
        <div class="rounded-2xl border border-blue-200/80 bg-white p-4 shadow-sm dark:border-blue-900/60 dark:bg-gray-900 transition-all hover:shadow-md">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-gray-500">المبلغ الإجمالي للعرض</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-950/60 dark:text-blue-400">
                    <span class="icon-dollar text-base"></span>
                </span>
            </div>
            <div class="flex items-baseline justify-between">
                <span class="text-2xl font-black text-blue-700 dark:text-blue-400">
                    {{ core()->formatPrice($quotation->grand_total, $quotation->currency_code) }}
                </span>
                <span class="rounded-md bg-blue-100 px-2 py-0.5 text-[11px] font-bold text-blue-800 dark:bg-blue-900 dark:text-blue-200">
                    {{ $quotation->currency_code }}
                </span>
            </div>
        </div>

        <!-- Stat 2: Items Count -->
        <div class="rounded-2xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900 transition-all hover:shadow-md">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-gray-500">عدد البنود المشمولة</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-400">
                    <span class="icon-cart text-base"></span>
                </span>
            </div>
            <div class="flex items-baseline justify-between">
                <span class="text-2xl font-black text-gray-900 dark:text-white">
                    {{ $quotation->items->count() }}
                </span>
                <span class="text-xs text-gray-400 font-medium">بند مختلف</span>
            </div>
        </div>

        <!-- Stat 3: Total Quantities -->
        <div class="rounded-2xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900 transition-all hover:shadow-md">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-gray-500">إجمالي كمية القطع</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-purple-50 text-purple-600 dark:bg-purple-950/60 dark:text-purple-400">
                    <span class="icon-product text-base"></span>
                </span>
            </div>
            <div class="flex items-baseline justify-between">
                <span class="text-2xl font-black text-gray-900 dark:text-white">
                    {{ $quotation->items->sum('qty') }}
                </span>
                <span class="text-xs text-gray-400 font-medium">قطعة / وحدة</span>
            </div>
        </div>

        <!-- Stat 4: Expiration -->
        <div class="rounded-2xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900 transition-all hover:shadow-md">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-gray-500">تاريخ انتهاء الصلاحية</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-950/60 dark:text-amber-400">
                    <span class="icon-clock text-base"></span>
                </span>
            </div>
            <div class="flex items-baseline justify-between">
                <span class="text-lg font-bold text-gray-800 dark:text-gray-200">
                    {{ $quotation->valid_until ? core()->formatDate($quotation->valid_until, 'Y-m-d') : 'غير محدد' }}
                </span>
                @if ($isExpired)
                    <span class="text-xs font-bold text-red-600 bg-red-50 dark:bg-red-950/40 px-2 py-0.5 rounded-full">منتهي</span>
                @else
                    <span class="text-xs font-bold text-emerald-600 bg-emerald-50 dark:bg-emerald-950/40 px-2 py-0.5 rounded-full">ساري</span>
                @endif
            </div>
        </div>
    </div>

    <!-- Main Two-Column Layout -->
    <div class="flex gap-5 max-xl:flex-wrap">
        <!-- Main Column (Products and Terms) -->
        <div class="flex flex-1 flex-col gap-5">
            
            <!-- Products Table Card -->
            <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                <div class="flex items-center justify-between border-b border-gray-100 pb-4 mb-4 dark:border-gray-800">
                    <h3 class="text-base font-bold text-gray-900 dark:text-white flex items-center gap-2">
                        <span class="icon-cart text-xl text-blue-600"></span>
                        المنتجات والبنود المشمولة في العرض
                    </h3>
                </div>

                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-800">
                    <table class="w-full text-start text-sm">
                        <thead class="bg-gray-50/80 text-xs font-bold text-gray-700 dark:bg-gray-800 dark:text-gray-300 border-b dark:border-gray-700">
                            <tr>
                                <th class="p-3 text-start">المنتج والمواصفات</th>
                                <th class="p-3 text-center">السعر الأصلي</th>
                                <th class="p-3 text-center">السعر</th>
                                <th class="p-3 text-center">الكمية</th>
                                <th class="p-3 text-center">الخصم</th>
                                <th class="p-3 text-center">المجموع الإجمالي</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($quotation->items as $item)
                                <tr class="transition-colors hover:bg-gray-50/60 dark:hover:bg-gray-800/40">
                                    <td class="p-3.5">
                                        <div class="flex items-start gap-3.5">
                                            <!-- Product Thumbnail -->
                                            <div class="h-12 w-12 flex-shrink-0 overflow-hidden rounded-lg border border-gray-200 bg-gray-50 dark:border-gray-700">
                                                @if ($item->image_url)
                                                    <img src="{{ $item->image_url }}" alt="{{ $item->name }}" class="h-full w-full object-cover">
                                                @else
                                                    <div class="flex h-full w-full items-center justify-center text-xs text-gray-400">
                                                        -
                                                    </div>
                                                @endif
                                            </div>

                                            <div>
                                                <p class="font-bold text-gray-900 dark:text-white">{{ $item->name }}</p>
                                                <p class="text-xs text-gray-500 font-mono">رمز: {{ $item->sku }}</p>

                                                <!-- Variant Attributes Pills -->
                                                @if (!empty($item->additional['attributes']))
                                                    <div class="flex flex-wrap gap-1 mt-1.5">
                                                        @foreach ($item->additional['attributes'] as $att)
                                                            <span class="rounded bg-blue-100/70 px-2 py-0.5 text-[11px] font-semibold text-blue-800 dark:bg-blue-900/60 dark:text-blue-300">
                                                                {{ $att['attribute_name'] ?? '' }}: {{ $att['option_label'] ?? '' }}
                                                            </span>
                                                        @endforeach
                                                    </div>
                                                @endif

                                                @if (!empty($item->description))
                                                    <div class="mt-1.5 rounded bg-gray-50 px-2.5 py-1 text-xs text-gray-600 dark:bg-gray-800/60 dark:text-gray-300 italic">
                                                        ملاحظة: {{ $item->description }}
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>

                                    <td class="p-3.5 text-center text-gray-400 line-through text-xs">
                                        {{ core()->formatPrice($item->price, $quotation->currency_code) }}
                                    </td>

                                    <td class="p-3.5 text-center font-bold text-gray-900 dark:text-white">
                                        {{ core()->formatPrice($item->custom_price, $quotation->currency_code) }}
                                    </td>

                                    <td class="p-3.5 text-center font-extrabold text-gray-900 dark:text-white">
                                        {{ $item->qty }}
                                    </td>

                                    <td class="p-3.5 text-center text-gray-500">
                                        {{ core()->formatPrice($item->discount_amount, $quotation->currency_code) }}
                                    </td>

                                    <td class="p-3.5 text-center font-black text-blue-600 dark:text-blue-400 text-sm">
                                        {{ core()->formatPrice($item->total, $quotation->currency_code) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Quotation Terms Card -->
            <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                <h3 class="text-base font-bold text-gray-900 dark:text-white border-b border-gray-100 pb-4 mb-4 dark:border-gray-800 flex items-center gap-2">
                    <span class="icon-file text-xl text-amber-600"></span>
                    الشروط والأحكام وملاحظات التسليم
                </h3>

                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <div class="rounded-xl bg-gray-50 p-4 dark:bg-gray-800/50">
                        <p class="text-xs font-bold text-blue-900 dark:text-blue-300 mb-1.5 flex items-center gap-1.5">
                            <span class="icon-dollar text-sm"></span>
                            شروط وطريقة الدفع المعتمدة:
                        </p>
                        <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed whitespace-pre-line">
                            {{ $quotation->payment_terms ?: 'الدفع حسب الاتفاق المعتمد بين الطرفين.' }}
                        </p>
                    </div>

                    <div class="rounded-xl bg-gray-50 p-4 dark:bg-gray-800/50">
                        <p class="text-xs font-bold text-blue-900 dark:text-blue-300 mb-1.5 flex items-center gap-1.5">
                            <span class="icon-ship text-sm"></span>
                            شروط الشحن والتسليم:
                        </p>
                        <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed whitespace-pre-line">
                            {{ $quotation->delivery_terms ?: 'التسليم فوري أو وفق الجدولة المتفق عليها.' }}
                        </p>
                    </div>

                    @if ($quotation->notes)
                        <div class="col-span-2 max-sm:col-span-1 rounded-xl bg-gray-50 p-4 dark:bg-gray-800/50">
                            <p class="text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                ملاحظات وتنبيهات عامة:
                            </p>
                            <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed whitespace-pre-line">
                                {{ $quotation->notes }}
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Sidebar Column (Customer & Financial Summary) -->
        <div class="flex w-[360px] flex-col gap-5 max-xl:w-full">
            
            <!-- Customer Card -->
            <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                <div class="flex items-center gap-3 border-b border-gray-100 pb-3 mb-4 dark:border-gray-800">
                    <div class="flex h-10 w-10 items-center justify-center rounded-full bg-blue-100 font-bold text-blue-700 dark:bg-blue-900 dark:text-blue-200 text-sm">
                        {{ mb_substr($quotation->customer_name, 0, 1) }}
                    </div>
                    <div>
                        <h4 class="text-sm font-bold text-gray-900 dark:text-white">
                            {{ $quotation->customer_name }}
                        </h4>
                        @if ($quotation->customer_company)
                            <p class="text-xs text-gray-500">{{ $quotation->customer_company }}</p>
                        @endif
                    </div>
                </div>

                <div class="grid gap-3 text-sm">
                    @if ($quotation->customer_phone)
                        <div>
                            <span class="text-xs text-gray-400 block mb-0.5">رقم الهاتف / الواتساب:</span>
                            <div class="flex items-center justify-between">
                                <a href="tel:{{ $quotation->customer_phone }}" class="font-mono font-bold text-gray-900 dark:text-white hover:text-blue-600">
                                    {{ $quotation->customer_phone }}
                                </a>
                                @php
                                    $cleanPhone = preg_replace('/[^0-9]/', '', $quotation->customer_phone);
                                @endphp
                                <a
                                    href="https://wa.me/{{ $cleanPhone }}"
                                    target="_blank"
                                    class="inline-flex items-center gap-1 rounded bg-emerald-50 px-2 py-0.5 text-xs font-bold text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300"
                                >
                                    واتساب
                                </a>
                            </div>
                        </div>
                    @endif

                    @if ($quotation->customer_email)
                        <div>
                            <span class="text-xs text-gray-400 block mb-0.5">البريد الإلكتروني:</span>
                            <a href="mailto:{{ $quotation->customer_email }}" class="font-medium text-blue-600 hover:underline break-all">
                                {{ $quotation->customer_email }}
                            </a>
                        </div>
                    @endif

                    @if ($quotation->customer_address)
                        <div>
                            <span class="text-xs text-gray-400 block mb-0.5">العنوان:</span>
                            <p class="text-gray-700 dark:text-gray-300">{{ $quotation->customer_address }}</p>
                        </div>
                    @endif

                    @if ($quotation->customer_id)
                        <div class="pt-2 border-t dark:border-gray-800">
                            <span class="inline-flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-md font-semibold dark:bg-emerald-950/40 dark:text-emerald-300">
                                <span class="icon-done text-sm"></span> عميل مسجل في المتجر (رقم #{{ $quotation->customer_id }})
                            </span>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Financial Summary Card -->
            <div class="rounded-xl border border-blue-200 bg-gradient-to-b from-white to-blue-50/30 p-5 shadow-sm dark:border-blue-900/60 dark:from-gray-900 dark:to-gray-900/90">
                <h4 class="text-sm font-bold text-gray-900 dark:text-white border-b border-gray-200/60 pb-3 mb-4 dark:border-gray-800 flex items-center justify-between">
                    <span class="flex items-center gap-2">
                        <span class="icon-dollar text-lg text-emerald-600"></span>
                        الملخص المالي النهائي
                    </span>
                    <span class="rounded bg-blue-100 px-2 py-0.5 text-[11px] font-bold text-blue-800 dark:bg-blue-900 dark:text-blue-200">
                        {{ $quotation->currency_code }}
                    </span>
                </h4>

                <div class="grid gap-2.5 text-sm">
                    <div class="flex items-center justify-between text-gray-600 dark:text-gray-400">
                        <span>المجموع الفرعي:</span>
                        <span class="font-bold text-gray-900 dark:text-white">
                            {{ core()->formatPrice($quotation->subtotal, $quotation->currency_code) }}
                        </span>
                    </div>

                    @if ($quotation->discount_amount > 0)
                        <div class="flex items-center justify-between text-emerald-600 dark:text-emerald-400">
                            <span>الخصم الممنوح:</span>
                            <span class="font-bold">
                                -{{ core()->formatPrice($quotation->discount_amount, $quotation->currency_code) }}
                            </span>
                        </div>
                    @endif

                    @if ($quotation->shipping_amount > 0)
                        <div class="flex items-center justify-between text-gray-600 dark:text-gray-400">
                            <span>تكلفة الشحن والتسليم:</span>
                            <span class="font-bold text-gray-900 dark:text-white">
                                {{ core()->formatPrice($quotation->shipping_amount, $quotation->currency_code) }}
                            </span>
                        </div>
                    @endif

                    @if ($quotation->tax_amount > 0)
                        <div class="flex items-center justify-between text-gray-600 dark:text-gray-400">
                            <span>الضريبة:</span>
                            <span class="font-bold text-gray-900 dark:text-white">
                                {{ core()->formatPrice($quotation->tax_amount, $quotation->currency_code) }}
                            </span>
                        </div>
                    @endif

                    <!-- Grand Total Highlight -->
                    <div style="background: linear-gradient(135deg, #1d4ed8 0%, #312e81 100%); color: #ffffff;" class="mt-2 rounded-xl p-4 text-white shadow-md">
                        <span class="text-xs font-semibold text-blue-100 block mb-1">
                            المبلغ الإجمالي المستحق:
                        </span>
                        <div class="flex items-baseline justify-between">
                            <span class="text-2xl font-black">
                                {{ core()->formatPrice($quotation->grand_total, $quotation->currency_code) }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Metadata Details Card -->
            <div class="rounded-xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900 text-xs text-gray-500 grid gap-2">
                <div class="flex justify-between items-center">
                    <span>قناة المتجر:</span>
                    <span class="font-bold text-gray-700 dark:text-gray-300">{{ $quotation->channel?->name ?? 'متجر هايست الرئيسي' }}</span>
                </div>
                <div class="flex justify-between items-center">
                    <span>الموظف المُعِدّ:</span>
                    <span class="font-bold text-gray-700 dark:text-gray-300">{{ $quotation->user?->name ?? 'مسؤول النظام' }}</span>
                </div>
                @if ($quotation->order_id)
                    <div class="flex justify-between items-center text-purple-600 font-bold pt-2 border-t dark:border-gray-800">
                        <span>رقم الطلب المرتبط:</span>
                        <a href="{{ route('admin.sales.orders.view', $quotation->order_id) }}" class="underline font-mono">
                            #{{ $quotation->order_id }}
                        </a>
                    </div>
                @endif
            </div>

        </div>
    </div>
</x-admin::layouts>
