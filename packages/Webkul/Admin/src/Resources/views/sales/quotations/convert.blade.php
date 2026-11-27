<x-admin::layouts>
    <!-- Title of the page -->
    <x-slot:title>
        تحويل عرض السعر #{{ $quotation->quotation_number }} إلى طلب مبيعات
    </x-slot>

    <!-- Top Action & Navigation Header Bar -->
    <div class="mb-5 flex items-center justify-between gap-4 max-sm:flex-wrap">
        <div class="grid gap-1">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-xl font-bold leading-6 text-gray-800 dark:text-white flex items-center gap-2">
                    <span class="icon-cart text-2xl text-emerald-600"></span>
                    <span>تحويل عرض السعر إلى طلب مبيعات:</span>
                    <span dir="ltr" class="font-mono text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-950/60 px-2.5 py-0.5 rounded-lg border border-blue-200 dark:border-blue-800 select-all">
                        #{{ $quotation->quotation_number }}
                    </span>
                </h1>

                <!-- Status Badge -->
                <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-0.5 text-xs font-bold whitespace-nowrap shadow-sm bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900">
                    <span class="icon-done text-xs"></span>
                    عرض معتمد ومقبول
                </span>
            </div>

            <p class="text-xs text-gray-500">
                مراجعة وتأكيد بيانات المستلم، عنوان التسليم، وطريقة الشحن والدفع لإصدار طلب مبيعات رسمي جديد من هذا العرض.
            </p>
        </div>

        <!-- Back to Quotation Button -->
        <div class="flex items-center gap-3">
            <a
                href="{{ route('admin.sales.quotations.view', $quotation->id) }}"
                class="transparent-button hover:bg-gray-200 dark:text-white dark:hover:bg-gray-800 flex items-center gap-1.5"
            >
                <span class="icon-arrow-right text-lg"></span>
                <span>العودة لعرض السعر</span>
            </a>
        </div>
    </div>

    <!-- Main Quotation Conversion Vue Component -->
    <v-quotation-convert
        :initial-quotation="{{ json_encode([
            'id'               => $quotation->id,
            'quotation_number' => $quotation->quotation_number,
            'customer_name'    => $quotation->customer_name,
            'customer_phone'   => $quotation->customer_phone,
            'customer_email'   => $quotation->customer_email,
            'customer_company' => $quotation->customer_company,
            'customer_address' => $quotation->customer_address,
            'subtotal'         => (float) $quotation->subtotal,
            'discount_amount'  => (float) $quotation->discount_amount,
            'shipping_amount'  => (float) $quotation->shipping_amount,
            'tax_amount'       => (float) $quotation->tax_amount,
            'grand_total'      => (float) $quotation->grand_total,
            'currency_code'    => $quotation->currency_code ?: 'USD',
            'items_count'      => $quotation->items->count(),
            'total_qty'        => (float) $quotation->items->sum('qty'),
            'items'            => $quotation->items->map(function ($item) {
                return [
                    'id'           => $item->id,
                    'name'         => $item->name,
                    'sku'          => $item->sku ?: '—',
                    'qty'          => (float) $item->qty,
                    'custom_price' => (float) $item->custom_price,
                    'total'        => (float) $item->total,
                ];
            })->values(),
        ]) }}"
        :initial-addresses="{{ json_encode($addresses) }}"
        :initial-default-address="{{ json_encode($defaultAddress) }}"
        :initial-shipping-methods="{{ json_encode($shippingMethods) }}"
        :initial-payment-methods="{{ json_encode($paymentMethods) }}"
        post-url="{{ route('admin.sales.quotations.convert_to_order', $quotation->id) }}"
        back-url="{{ route('admin.sales.quotations.view', $quotation->id) }}"
    ></v-quotation-convert>

    @pushOnce('scripts')
        <script type="text/x-template" id="v-quotation-convert-template">
            <div class="w-full">
                <form @submit.prevent="submitConversion" class="w-full flex flex-col gap-5">
                    
                    <!-- Section 1: Customer Profile Overview -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900 w-full">
                        <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
                            <div class="flex items-center gap-3.5 min-w-0">
                                <div class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-xl bg-blue-100 font-bold text-blue-700 dark:bg-blue-900 dark:text-blue-200 text-lg">
                                    @{{ (quotation.customer_name || 'ع').charAt(0) }}
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-base font-bold text-gray-900 dark:text-white truncate">
                                            @{{ quotation.customer_name }}
                                        </h3>
                                        <span v-if="quotation.customer_company" class="rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                            @{{ quotation.customer_company }}
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-3 text-xs text-gray-500 font-mono mt-1">
                                        <span v-if="quotation.customer_phone" class="flex items-center gap-1">
                                            <span class="icon-phone text-xs"></span>
                                            @{{ quotation.customer_phone }}
                                        </span>
                                        <span v-if="quotation.customer_phone && quotation.customer_email">•</span>
                                        <span v-if="quotation.customer_email" class="flex items-center gap-1 font-sans">
                                            <span class="icon-mail text-xs"></span>
                                            @{{ quotation.customer_email }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <span class="rounded-lg bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-700 dark:bg-blue-950/50 dark:text-blue-300 border border-blue-200 dark:border-blue-900">
                                    @{{ quotation.items_count }} منتجات (@{{ quotation.total_qty }} قطعة)
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Section 2: Receiver Details & Delivery Address -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900 w-full">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-3 mb-4 dark:border-gray-800">
                            <h2 class="text-base font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600 text-xs font-bold text-white">1</span>
                                <span>بيانات المستلم وعنوان التوصيل</span>
                            </h2>
                            <span class="text-xs text-gray-500">
                                تحقق من عنوان التسليم أو اختر من العناوين المحفوظة
                            </span>
                        </div>

                        <!-- Saved Customer Addresses Dropdown Selector -->
                        <div v-if="addresses.length > 0" class="mb-4">
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5 flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    <span class="icon-location text-base text-blue-600"></span>
                                    <span>اختر من العناوين المحفوظة مسبقاً للعميل (لتعبئة البيانات تلقائياً):</span>
                                </span>
                                <span class="text-[11px] text-gray-400">@{{ addresses.length }} عناوين مسجلة</span>
                            </label>

                            <select
                                v-model="selectedAddressId"
                                @change="onAddressDropdownChange"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-gray-800 focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white cursor-pointer shadow-sm"
                            >
                                <option :value="null">-- أدخل بيانات عنوان جديد يدوياً بالأسفل --</option>
                                <option
                                    v-for="addr in addresses"
                                    :key="addr.id"
                                    :value="addr.id"
                                >
                                    @{{ addr.name }} — @{{ addr.address1 }} (@{{ addr.city }} - @{{ addr.phone }}) @{{ addr.is_default ? '★ [العنوان الافتراضي]' : '' }}
                                </option>
                            </select>
                        </div>

                        <!-- Address Form Fields Grid -->
                        <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1 rounded-xl border border-gray-100 p-4 bg-gray-50/50 dark:border-gray-800 dark:bg-gray-800/40">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    اسم المستلم الأول <span class="text-red-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    v-model="form.shipping_address.first_name"
                                    required
                                    placeholder="الاسم الأول للمستلم"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-800 focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    اسم العائلة / اللقب
                                </label>
                                <input
                                    type="text"
                                    v-model="form.shipping_address.last_name"
                                    placeholder="اسم العائلة أو اللقب"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-800 focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    رقم الهاتف للتوصيل <span class="text-red-500">*</span>
                                </label>
                                <input
                                    type="tel"
                                    v-model="form.shipping_address.phone"
                                    required
                                    dir="ltr"
                                    placeholder="777000000"
                                    class="w-full text-end font-mono rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-800 focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    المدينة <span class="text-red-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    v-model="form.shipping_address.city"
                                    required
                                    placeholder="صنعاء / عدن / حضرموت..."
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-800 focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>

                            <div class="col-span-2 max-sm:col-span-1">
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    العنوان التفصيلي للتسليم <span class="text-red-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    v-model="form.shipping_address.address1"
                                    required
                                    placeholder="الشارع، الحي، أقرب معلم، رقم المبنى..."
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-800 focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>

                            <div class="col-span-2 max-sm:col-span-1">
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    اسم الشركة / المؤسسة (اختياري)
                                </label>
                                <input
                                    type="text"
                                    v-model="form.shipping_address.company_name"
                                    placeholder="اسم المؤسسة أو الشركة إن وجد"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-800 focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Section 3: Shipping & Delivery Method (Dedicated Section) -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900 w-full">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-3 mb-4 dark:border-gray-800">
                            <h2 class="text-base font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600 text-xs font-bold text-white">2</span>
                                <span>طريقة الشحن والتوصيل</span>
                            </h2>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                <span class="icon-truck text-base text-blue-600 ltr:mr-1 rtl:ml-1 align-middle"></span>
                                <span>حدد طريقة الشحن والتوصيل:</span>
                                <span class="text-red-500">*</span>
                            </label>

                            <select
                                v-model="form.shipping_method"
                                @change="onShippingSelectChange"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-3 text-sm font-bold text-gray-800 focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white cursor-pointer shadow-sm"
                            >
                                <option
                                    v-for="sm in shippingMethods"
                                    :key="sm.code"
                                    :value="sm.code"
                                >
                                    @{{ sm.title }} — (@{{ sm.rate > 0 ? formatPrice(sm.rate) : 'مجاني' }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Section 4: Payment Method (Dedicated Section) -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900 w-full">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-3 mb-4 dark:border-gray-800">
                            <h2 class="text-base font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600 text-xs font-bold text-white">3</span>
                                <span>طريقة الدفع المعتمدة</span>
                            </h2>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                <span class="icon-dollar text-base text-emerald-600 ltr:mr-1 rtl:ml-1 align-middle"></span>
                                <span>حدد طريقة الدفع المعتمدة:</span>
                                <span class="text-red-500">*</span>
                            </label>

                            <select
                                v-model="form.payment_method"
                                @change="onPaymentSelectChange"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-3 text-sm font-bold text-gray-800 focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white cursor-pointer shadow-sm"
                            >
                                <option
                                    v-for="pm in paymentMethods"
                                    :key="pm.method"
                                    :value="pm.method"
                                >
                                    @{{ pm.method_title }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Section 5: Items Preview Table (Dedicated Section) -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900 w-full">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-3 mb-4 dark:border-gray-800">
                            <h2 class="text-base font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600 text-xs font-bold text-white">4</span>
                                <span>الأصناف والمنتجات المشمولة في العرض والطلب (@{{ quotation.items.length }})</span>
                            </h2>
                        </div>

                        <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-800">
                            <table class="w-full text-start text-sm">
                                <thead class="bg-gray-50/80 text-xs font-bold text-gray-700 dark:bg-gray-800 dark:text-gray-300 border-b dark:border-gray-700">
                                    <tr>
                                        <th class="p-3 text-start">#</th>
                                        <th class="p-3 text-start">اسم المنتج / البيان</th>
                                        <th class="p-3 text-start">رمز الصنف (SKU)</th>
                                        <th class="p-3 text-center">الكمية</th>
                                        <th class="p-3 text-end">السعر المعتمد</th>
                                        <th class="p-3 text-end">الإجمالي</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    <tr v-for="(item, idx) in quotation.items" :key="item.id" class="hover:bg-gray-50/60 dark:hover:bg-gray-800/40">
                                        <td class="p-3 text-gray-400 font-mono">@{{ idx + 1 }}</td>
                                        <td class="p-3 font-bold text-gray-900 dark:text-white">@{{ item.name }}</td>
                                        <td class="p-3 font-mono text-gray-500 text-xs">@{{ item.sku }}</td>
                                        <td class="p-3 text-center font-bold font-mono">@{{ item.qty }}</td>
                                        <td class="p-3 text-end font-mono text-gray-700 dark:text-gray-300">@{{ formatPrice(item.custom_price) }}</td>
                                        <td class="p-3 text-end font-bold font-mono text-gray-900 dark:text-white">@{{ formatPrice(item.total) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Section 6: Financial Summary & Confirmation (Dedicated Full-Width Section) -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900 w-full">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-3 mb-5 dark:border-gray-800">
                            <h2 class="text-base font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600 text-xs font-bold text-white">5</span>
                                <span>الملخص المالي النهائي وتأكيد الطلب</span>
                            </h2>
                            <span class="rounded bg-blue-100 px-2.5 py-1 text-xs font-bold text-blue-800 dark:bg-blue-900 dark:text-blue-200">
                                العملة: @{{ quotation.currency_code }}
                            </span>
                        </div>

                        <!-- Financial Summary Cards Grid -->
                        <div class="grid grid-cols-4 gap-4 max-lg:grid-cols-2 max-sm:grid-cols-1 mb-6">
                            
                            <!-- Subtotal -->
                            <div class="rounded-xl border border-gray-200/80 p-4 bg-gray-50/50 dark:border-gray-800 dark:bg-gray-800/40">
                                <span class="text-xs text-gray-500 block mb-1">المجموع الفرعي:</span>
                                <span class="text-lg font-bold font-mono text-gray-900 dark:text-white">
                                    @{{ formatPrice(quotation.subtotal) }}
                                </span>
                            </div>

                            <!-- Discount -->
                            <div class="rounded-xl border border-gray-200/80 p-4 bg-gray-50/50 dark:border-gray-800 dark:bg-gray-800/40">
                                <span class="text-xs text-gray-500 block mb-1">الخصم الممنوح:</span>
                                <span class="text-lg font-bold font-mono" :class="quotation.discount_amount > 0 ? 'text-emerald-600' : 'text-gray-400'">
                                    @{{ quotation.discount_amount > 0 ? '-' + formatPrice(quotation.discount_amount) : '0.00 ' + quotation.currency_code }}
                                </span>
                            </div>

                            <!-- Shipping Fee -->
                            <div class="rounded-xl border border-gray-200/80 p-4 bg-gray-50/50 dark:border-gray-800 dark:bg-gray-800/40">
                                <span class="text-xs text-gray-500 block mb-1">تكلفة الشحن والتوصيل:</span>
                                <span class="text-lg font-bold font-mono" :class="form.shipping_amount > 0 ? 'text-blue-600' : 'text-emerald-600'">
                                    @{{ form.shipping_amount > 0 ? formatPrice(form.shipping_amount) : 'مجاني' }}
                                </span>
                            </div>

                            <!-- Tax -->
                            <div class="rounded-xl border border-gray-200/80 p-4 bg-gray-50/50 dark:border-gray-800 dark:bg-gray-800/40">
                                <span class="text-xs text-gray-500 block mb-1">الضريبة:</span>
                                <span class="text-lg font-bold font-mono text-gray-900 dark:text-white">
                                    @{{ formatPrice(quotation.tax_amount) }}
                                </span>
                            </div>

                        </div>

                        <!-- Grand Total Highlight Banner -->
                        <div class="rounded-xl bg-gradient-to-r from-blue-700 via-indigo-700 to-blue-800 p-5 text-white shadow-md mb-6 flex items-center justify-between max-sm:flex-col max-sm:items-start max-sm:gap-3">
                            <div>
                                <span class="text-xs font-medium text-blue-100 block mb-1">
                                    المبلغ الإجمالي النهائي المطلوب سداده:
                                </span>
                                <span class="text-3xl font-black font-mono">
                                    @{{ formatPrice(computedGrandTotal) }}
                                </span>
                            </div>
                            <div class="text-end max-sm:text-start">
                                <span class="rounded-full bg-white/20 backdrop-blur-sm px-3.5 py-1 text-xs font-bold text-white border border-white/20">
                                    @{{ quotation.items_count }} منتجات (@{{ quotation.total_qty }} قطعة)
                                </span>
                            </div>
                        </div>

                        <!-- Submit and Actions Row -->
                        <div class="flex items-center justify-between gap-4 max-sm:flex-wrap pt-2">
                            <button
                                type="submit"
                                :disabled="isSubmitting"
                                class="primary-button text-base py-3 px-8 cursor-pointer"
                                style="background-color: #059669; border-color: #059669;"
                            >
                                <span v-if="isSubmitting" class="icon-refresh animate-spin text-base ltr:mr-2 rtl:ml-2"></span>
                                <span v-else class="icon-cart text-xl ltr:mr-2 rtl:ml-2"></span>
                                <span>@{{ isSubmitting ? 'جاري إنشاء طلب المبيعات...' : 'تأكيد وإنشاء طلب المبيعات الرسمي' }}</span>
                            </button>

                            <a
                                :href="backUrl"
                                class="transparent-button text-xs py-2.5 px-4 text-center"
                            >
                                إلغاء والعودة لتفاصيل عرض السعر
                            </a>
                        </div>
                    </div>

                </form>
            </div>
        </script>

        <script type="module">
            app.component('v-quotation-convert', {
                template: '#v-quotation-convert-template',

                props: {
                    initialQuotation: {
                        type: Object,
                        required: true,
                    },
                    initialAddresses: {
                        type: Array,
                        default: () => [],
                    },
                    initialDefaultAddress: {
                        type: Object,
                        default: () => ({}),
                    },
                    initialShippingMethods: {
                        type: Array,
                        default: () => [],
                    },
                    initialPaymentMethods: {
                        type: Array,
                        default: () => [],
                    },
                    postUrl: {
                        type: String,
                        required: true,
                    },
                    backUrl: {
                        type: String,
                        required: true,
                    },
                },

                data() {
                    return {
                        isSubmitting: false,
                        quotation: this.initialQuotation,
                        addresses: this.initialAddresses,
                        shippingMethods: this.initialShippingMethods,
                        paymentMethods: this.initialPaymentMethods,
                        selectedAddressId: null,

                        form: {
                            shipping_method: 'homedelivery_flatrate',
                            shipping_method_title: 'توصيل مباشر للعنوان أو المنزل',
                            shipping_amount: (this.initialQuotation && this.initialQuotation.shipping_amount) ? Number(this.initialQuotation.shipping_amount) : 0,
                            payment_method: 'cashondelivery',
                            payment_method_title: 'الدفع نقدياً عند الاستلام',
                            use_for_shipping: 1,
                            shipping_address: {
                                first_name: '',
                                last_name: '',
                                phone: '',
                                email: '',
                                company_name: '',
                                address1: '',
                                city: 'صنعاء',
                                state: 'صنعاء',
                                country: 'YE',
                                postcode: '00000',
                            },
                            billing_address: {},
                        },
                    };
                },

                computed: {
                    computedGrandTotal() {
                        const subtotal = Number(this.quotation.subtotal || 0);
                        const discount = Number(this.quotation.discount_amount || 0);
                        const tax = Number(this.quotation.tax_amount || 0);
                        const shipping = Number(this.form.shipping_amount || 0);

                        return Math.max(0, subtotal - discount + tax + shipping);
                    },
                },

                created() {
                    if (this.initialDefaultAddress) {
                        this.form.shipping_address = { ...this.initialDefaultAddress };
                    }

                    if (this.addresses && this.addresses.length > 0) {
                        const defaultAddr = this.addresses.find(a => a.is_default) || this.addresses[0];
                        this.selectCustomerAddress(defaultAddr);
                    }

                    if (this.shippingMethods && this.shippingMethods.length > 0) {
                        this.form.shipping_method = this.shippingMethods[0].code;
                        this.form.shipping_method_title = this.shippingMethods[0].title;
                        this.form.shipping_amount = Number(this.shippingMethods[0].rate || 0);
                    }

                    if (this.paymentMethods && this.paymentMethods.length > 0) {
                        this.form.payment_method = this.paymentMethods[0].method;
                        this.form.payment_method_title = this.paymentMethods[0].method_title;
                    }
                },

                methods: {
                    formatPrice(val) {
                        const num = Number(val || 0);
                        return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + (this.quotation.currency_code || 'USD');
                    },

                    onAddressDropdownChange() {
                        if (!this.selectedAddressId) {
                            return;
                        }
                        const addr = this.addresses.find(a => a.id === this.selectedAddressId);
                        if (addr) {
                            this.selectCustomerAddress(addr);
                        }
                    },

                    selectCustomerAddress(addr) {
                        this.selectedAddressId = addr.id;
                        this.form.shipping_address = {
                            first_name: addr.first_name,
                            last_name: addr.last_name || '-',
                            phone: addr.phone || '',
                            email: this.quotation.customer_email || 'guest@higest.store',
                            company_name: addr.company_name || '',
                            address1: addr.address1 || '',
                            city: addr.city || 'صنعاء',
                            state: addr.state || 'صنعاء',
                            country: addr.country || 'YE',
                            postcode: addr.postcode || '00000',
                        };
                    },

                    onShippingSelectChange() {
                        const sm = this.shippingMethods.find(m => m.code === this.form.shipping_method);
                        if (sm) {
                            this.form.shipping_method_title = sm.title;
                            this.form.shipping_amount = Number(sm.rate || 0);
                        }
                    },

                    onPaymentSelectChange() {
                        const pm = this.paymentMethods.find(m => m.method === this.form.payment_method);
                        if (pm) {
                            this.form.payment_method_title = pm.method_title;
                        }
                    },

                    getSelectedShipping() {
                        return this.shippingMethods.find(m => m.code === this.form.shipping_method) || this.shippingMethods[0];
                    },

                    getSelectedPayment() {
                        return this.paymentMethods.find(m => m.method === this.form.payment_method) || this.paymentMethods[0];
                    },

                    submitConversion() {
                        const addr = this.form.shipping_address;
                        if (!addr.first_name || !addr.phone || !addr.address1) {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: 'يرجى استكمال اسم المستلم، رقم الهاتف، وتفاصيل عنوان التسليم.',
                            });
                            return;
                        }

                        this.isSubmitting = true;

                        this.$axios.post(this.postUrl, this.form)
                            .then(res => {
                                this.$emitter.emit('add-flash', {
                                    type: 'success',
                                    message: res.data.message || 'تم تحويل عرض السعر إلى طلب مبيعات بنجاح.',
                                });

                                if (res.data?.redirect_url) {
                                    window.location.href = res.data.redirect_url;
                                } else {
                                    window.location.href = this.backUrl;
                                }
                            })
                            .catch(err => {
                                this.$emitter.emit('add-flash', {
                                    type: 'error',
                                    message: err.response?.data?.message || 'حدث خطأ أثناء تحويل عرض السعر إلى طلب.',
                                });
                            })
                            .finally(() => {
                                this.isSubmitting = false;
                            });
                    },
                },
            });
        </script>
    @endPushOnce
</x-admin::layouts>
