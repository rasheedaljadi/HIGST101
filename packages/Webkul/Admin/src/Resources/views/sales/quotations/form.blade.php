@php
    $currencies = $currencies ?? (app(\Webkul\Admin\Http\Controllers\Sales\QuotationController::class)->getCurrenciesWithRates());
    $baseCurrency = $baseCurrency ?? core()->getBaseCurrencyCode();
@endphp

<v-quotation-form
    action-url="{{ $actionUrl }}"
    method="{{ $method ?? 'post' }}"
    customer-search-url="{{ route('admin.sales.quotations.search_customers') }}"
    product-search-url="{{ route('admin.sales.quotations.search_products') }}"
    base-currency="{{ $baseCurrency }}"
></v-quotation-form>

@pushOnce('scripts')
    <script type="text/x-template" id="v-quotation-form-template">
        <form @submit.prevent="saveQuotation">
            <div class="flex gap-5 max-xl:flex-wrap">
                <!-- Main Content Column -->
                <div class="flex flex-1 flex-col gap-5">
                    
                    <!-- Customer Information Card -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm transition-all hover:shadow-md dark:border-gray-800 dark:bg-gray-900">
                        <!-- Card Header & Title -->
                        <div class="border-b border-gray-100 pb-4 mb-4 dark:border-gray-800">
                            <div class="flex items-center gap-3 mb-3">
                                <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600 dark:bg-blue-900/40 dark:text-blue-400">
                                    <span class="icon-customer-2 text-2xl"></span>
                                </div>
                                <div>
                                    <h3 class="text-base font-bold text-gray-900 dark:text-white">
                                        بيانات العميل والجهة المستفيدة
                                    </h3>
                                    <p class="text-xs text-gray-500">
                                        يمكنك اختيار عميل مسجل بالنظام أو كتابة بيانات العميل/الجهة يدوياً
                                    </p>
                                </div>
                            </div>

                            <!-- Customer Mode Selector Pills Under the Title -->
                            <div class="flex items-center gap-2 pt-1">
                                <div class="inline-flex rounded-lg bg-gray-100 p-1 dark:bg-gray-800">
                                    <button
                                        type="button"
                                        @click="switchCustomerType('registered')"
                                        :class="customerType === 'registered' ? 'bg-white text-blue-600 shadow-sm dark:bg-gray-700 dark:text-white font-bold' : 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white'"
                                        class="inline-flex items-center gap-2 rounded-md px-4 py-2 text-xs font-medium transition-all"
                                    >
                                        <span class="icon-customer text-base"></span>
                                        عميل مسجل في المتجر
                                    </button>
                                    <button
                                        type="button"
                                        @click="switchCustomerType('manual')"
                                        :class="customerType === 'manual' ? 'bg-white text-blue-600 shadow-sm dark:bg-gray-700 dark:text-white font-bold' : 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white'"
                                        class="inline-flex items-center gap-2 rounded-md px-4 py-2 text-xs font-medium transition-all"
                                    >
                                        <span class="icon-edit text-base"></span>
                                        عميل يدوي / جهة جديدة
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Auto Create Customer Notification Banner -->
                        <div v-if="customerType === 'manual'" class="mb-5 flex items-center gap-2.5 rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 text-xs text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-300">
                            <span class="icon-done text-base text-emerald-600 flex-shrink-0"></span>
                            <div>
                                <p class="font-bold">حفظ حساب العميل تلقائياً:</p>
                                <p class="text-[11px] text-emerald-700 dark:text-emerald-400">سيقوم النظام بإنشاء وتوثيق حساب رسمي للعميل وعنوانه تلقائياً في قاعدة بيانات المتجر عند حفظ عرض السعر.</p>
                            </div>
                        </div>

                        <!-- Registered Customer Live Autocomplete Search -->
                        <div v-if="customerType === 'registered'" class="relative mb-5 rounded-lg border border-blue-100 bg-blue-50/40 p-3.5 dark:border-blue-900/40 dark:bg-blue-950/20">
                            <label class="block text-xs font-bold text-blue-900 dark:text-blue-300 mb-1.5 flex items-center justify-between">
                                <span>البحث الفوري في قاعدة بيانات العملاء:</span>
                                <span v-if="form.customer_id" class="text-emerald-600 font-semibold flex items-center gap-1 text-[11px]">
                                    <span class="icon-done text-sm"></span> تم اختيار العميل بنجاح
                                </span>
                            </label>
                            
                            <div class="relative">
                                <input
                                    type="text"
                                    v-model="customerSearchQuery"
                                    @input="onCustomerSearch"
                                    placeholder="اكتب اسم العميل، رقم الهاتف، أو البريد الإلكتروني للبحث..."
                                    class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                                <div class="absolute ltr:right-3 rtl:left-3 top-3 flex items-center gap-2">
                                    <span v-if="isSearchingCustomers" class="icon-refresh animate-spin text-sm text-blue-600"></span>
                                    <span v-else class="icon-search text-gray-400"></span>
                                </div>
                            </div>

                            <!-- Live Dropdown Results -->
                            <div
                                v-if="customerSearchResults.length > 0"
                                class="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-xl border border-gray-200 bg-white shadow-xl dark:border-gray-700 dark:bg-gray-800"
                            >
                                <div
                                    v-for="c in customerSearchResults"
                                    :key="c.id"
                                    @click="selectCustomer(c)"
                                    class="flex cursor-pointer items-center justify-between border-b border-gray-100 p-3 transition-colors hover:bg-blue-50/80 dark:border-gray-700 dark:hover:bg-gray-700/80"
                                >
                                    <div class="flex items-center gap-3">
                                        <div class="flex h-9 w-9 items-center justify-center rounded-full bg-blue-100 font-bold text-blue-700 dark:bg-blue-900 dark:text-blue-200 text-sm">
                                            @{{ c.name.charAt(0) }}
                                        </div>
                                        <div>
                                            <p class="font-bold text-sm text-gray-900 dark:text-white">@{{ c.name }}</p>
                                            <p class="text-xs text-gray-500">@{{ c.email || 'بدون بريد إلكتروني' }}</p>
                                        </div>
                                    </div>
                                    <div class="text-start rtl:text-left">
                                        <span class="inline-block rounded bg-gray-100 px-2 py-0.5 text-xs font-mono font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300">
                                            @{{ c.phone || 'بدون هاتف' }}
                                        </span>
                                        <p v-if="c.company" class="text-[11px] text-gray-400 mt-0.5">@{{ c.company }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Customer Form Input Fields Grid -->
                        <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    اسم العميل / المستفيد <span class="text-red-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    v-model="form.customer_name"
                                    required
                                    placeholder="مثال: المهندس أحمد سالم أو شركة النور للتجارة"
                                    class="w-full rounded-lg border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    رقم الهاتف / الواتساب
                                </label>
                                <input
                                    type="tel"
                                    v-model="form.customer_phone"
                                    dir="ltr"
                                    placeholder="777123456"
                                    class="w-full text-end rounded-lg border border-gray-300 px-3.5 py-2 text-sm font-mono focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    البريد الإلكتروني
                                </label>
                                <input
                                    type="email"
                                    v-model="form.customer_email"
                                    dir="ltr"
                                    placeholder="customer@domain.com"
                                    class="w-full text-end rounded-lg border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    اسم الشركة / المؤسسة (اختياري)
                                </label>
                                <input
                                    type="text"
                                    v-model="form.customer_company"
                                    placeholder="مثال: المؤسسة العامة للاتصالات"
                                    class="w-full rounded-lg border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>

                            <div class="col-span-2 max-sm:col-span-1">
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    العنوان والمدينة
                                </label>
                                <input
                                    type="text"
                                    v-model="form.customer_address"
                                    placeholder="مثال: اليمن - صنعاء - شارع حدة - برج الأمل"
                                    class="w-full rounded-lg border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Quotation Items Card -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm transition-all hover:shadow-md dark:border-gray-800 dark:bg-gray-900">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-4 mb-4 dark:border-gray-800">
                            <div class="flex items-center gap-3">
                                <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 dark:bg-emerald-900/40 dark:text-emerald-400">
                                    <span class="icon-cart text-2xl"></span>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-base font-bold text-gray-900 dark:text-white">
                                            المنتجات والبنود في عرض السعر
                                        </h3>
                                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-extrabold text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300">
                                            @{{ form.items.length }} منتج
                                        </span>
                                    </div>
                                    <p class="text-xs text-gray-500">
                                        ابحث عن المنتجات وأضفها مع إمكانية تعديل السعر والكمية والمواصفات
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Live Product Search & Catalog Action Bar -->
                        <div class="relative mb-5">
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300">
                                    إضافة منتج جديد إلى عرض السعر:
                                </label>
                                <button
                                    type="button"
                                    @click="openCatalogModal"
                                    class="inline-flex items-center gap-1.5 text-xs font-bold text-blue-600 hover:text-blue-800 dark:text-blue-400 hover:underline"
                                >
                                    <span class="icon-product text-sm"></span>
                                    استعراض الكتالوج الشامل
                                </button>
                            </div>

                            <div class="flex gap-2">
                                <div class="relative flex-1">
                                    <input
                                        type="text"
                                        v-model="productSearchQuery"
                                        @input="onProductSearch"
                                        @focus="onProductFocus"
                                        placeholder="ابحث باسم المنتج أو رمز الـ SKU لإضافته فوراً إلى العرض..."
                                        class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                    />
                                    <div class="absolute ltr:right-3 rtl:left-3 top-3 flex items-center gap-2">
                                        <button
                                            v-if="productSearchQuery"
                                            type="button"
                                            @click="clearProductSearch"
                                            class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
                                            title="مسح البحث"
                                        >
                                            <span class="icon-cancel text-sm"></span>
                                        </button>
                                        <span v-if="isSearchingProducts" class="icon-refresh animate-spin text-sm text-blue-600"></span>
                                        <span v-else class="icon-search text-gray-400"></span>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    @click="openCatalogModal"
                                    class="inline-flex items-center gap-2 rounded-lg bg-blue-50 border border-blue-200 px-4 py-2.5 text-xs font-bold text-blue-700 hover:bg-blue-100 dark:bg-blue-900/30 dark:border-blue-800 dark:text-blue-300 transition-all shrink-0 active:scale-95"
                                >
                                    <span class="icon-product text-base"></span>
                                    استعراض الكتالوج
                                </button>
                            </div>

                            <!-- Live Product Search Results Dropdown -->
                            <div
                                v-if="isProductDropdownOpen && (productSearchResults.length > 0 || isSearchingProducts || hasSearchedProducts)"
                                class="absolute z-30 mt-1 max-h-96 w-full overflow-y-auto rounded-xl border border-gray-200 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-800"
                            >
                                <div class="flex items-center justify-between border-b border-gray-100 bg-gray-50/90 px-4 py-2.5 dark:border-gray-700 dark:bg-gray-800/90 sticky top-0 z-10 backdrop-blur-sm">
                                    <span class="text-xs font-bold text-gray-700 dark:text-gray-300 flex items-center gap-2">
                                        <span v-if="productSearchQuery">نتائج البحث عن "@{{ productSearchQuery }}" (@{{ productSearchResults.length }})</span>
                                        <span v-else>أحدث المنتجات المتوفرة (@{{ productSearchResults.length }})</span>
                                    </span>
                                    <button
                                        type="button"
                                        @click="isProductDropdownOpen = false"
                                        class="rounded px-2 py-0.5 text-xs text-gray-500 hover:bg-gray-200 hover:text-gray-800 dark:hover:bg-gray-700 font-bold"
                                    >
                                        إغلاق ✕
                                    </button>
                                </div>

                                <!-- Loading State -->
                                <div v-if="isSearchingProducts" class="p-8 text-center text-gray-500">
                                    <span class="icon-refresh animate-spin text-2xl text-blue-600 block mb-2 mx-auto"></span>
                                    <span class="text-xs">جاري البحث في قاعدة بيانات المنتجات...</span>
                                </div>

                                <!-- Empty State -->
                                <div v-else-if="productSearchResults.length === 0" class="p-8 text-center">
                                    <span class="icon-search text-3xl text-gray-300 block mb-2 mx-auto"></span>
                                    <p class="text-sm font-bold text-gray-700 dark:text-gray-300">لم يتم العثور على منتجات مطابقة</p>
                                    <p class="text-xs text-gray-500 mt-1">جرّب البحث باسم آخر، أو رمز SKU، أو استعرض الكتالوج</p>
                                </div>

                                <!-- Products List -->
                                <div v-else>
                                    <div
                                        v-for="p in productSearchResults"
                                        :key="p.id"
                                        class="border-b border-gray-100 p-3.5 transition-colors hover:bg-blue-50/40 dark:border-gray-700 dark:hover:bg-gray-700/60"
                                    >
                                        <div class="flex items-center gap-3.5">
                                            <!-- Product Thumbnail -->
                                            <div class="h-14 w-14 flex-shrink-0 overflow-hidden rounded-lg border border-gray-200 bg-gray-50 dark:border-gray-700">
                                                <img
                                                    v-if="p.image_url"
                                                    :src="p.image_url"
                                                    class="h-full w-full object-cover"
                                                    :alt="p.name"
                                                />
                                                <div v-else class="flex h-full w-full items-center justify-center text-gray-400 text-xs">
                                                    بدون صورة
                                                </div>
                                            </div>

                                            <!-- Product Info -->
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-bold text-gray-900 dark:text-white truncate">@{{ p.name }}</p>
                                                <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500 mt-1">
                                                    <span class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-gray-700 dark:bg-gray-700 dark:text-gray-300">
                                                        رمز: @{{ p.sku }}
                                                    </span>
                                                    <span>•</span>
                                                    <span class="font-bold text-emerald-600 dark:text-emerald-400">
                                                        السعر: @{{ p.formatted_price }}
                                                    </span>
                                                </div>
                                            </div>

                                            <!-- Add Button for Simple Product -->
                                            <div v-if="!p.variants || p.variants.length === 0">
                                                <button
                                                    type="button"
                                                    @click="addProductToQuotation(p)"
                                                    class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-bold text-white shadow-sm transition-all hover:bg-blue-700 active:scale-95"
                                                >
                                                    <span class="icon-plus text-base"></span>
                                                    إضافة للعرض
                                                </button>
                                            </div>
                                        </div>

                                        <!-- If Configurable with Variants Choices -->
                                        <div v-if="p.variants && p.variants.length > 0" class="mt-3 ltr:pl-16 rtl:pr-16 border-t border-dashed border-gray-200 pt-3 dark:border-gray-700">
                                            <p class="text-xs font-bold text-gray-700 dark:text-gray-300 mb-2">
                                                المتغيرات والخيارات المتوفرة (اختر لإضافته للعرض):
                                            </p>
                                            <div class="flex flex-wrap gap-2">
                                                <button
                                                    v-for="v in p.variants"
                                                    :key="v.id"
                                                    type="button"
                                                    @click="addVariantToQuotation(p, v)"
                                                    class="group inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs shadow-sm transition-all hover:border-blue-500 hover:bg-blue-50 dark:border-gray-700 dark:bg-gray-800 dark:hover:border-blue-400"
                                                >
                                                    <span class="font-bold text-gray-800 dark:text-gray-200">@{{ v.name || v.sku }}</span>
                                                    <span v-for="att in v.attributes" :key="att.option_id" class="rounded bg-blue-100/60 px-1.5 py-0.5 text-[11px] font-semibold text-blue-800 dark:bg-blue-900/60 dark:text-blue-300">
                                                        @{{ att.attribute_name }}: @{{ att.option_label }}
                                                    </span>
                                                    <span class="font-bold text-emerald-600 dark:text-emerald-400">@{{ v.formatted_price }}</span>
                                                    <span class="rounded bg-blue-600 px-1 text-white text-[10px] font-bold">+</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Items Table -->
                        <div v-if="form.items.length > 0" class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-800">
                            <table class="w-full text-start text-sm">
                                <thead class="bg-gray-50/80 text-xs font-bold text-gray-700 dark:bg-gray-800 dark:text-gray-300 border-b dark:border-gray-700">
                                    <tr>
                                        <th class="p-3 text-start">تفاصيل المنتج والمواصفات</th>
                                        <th class="p-3 text-center w-36">السعر</th>
                                        <th class="p-3 text-center w-28">الكمية</th>
                                        <th class="p-3 text-center w-32">خصم البند</th>
                                        <th class="p-3 text-center w-36">المجموع الإجمالي</th>
                                        <th class="p-3 text-center w-14"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    <tr v-for="(item, index) in form.items" :key="index" class="transition-colors hover:bg-blue-50/30 dark:hover:bg-gray-800/50">
                                        <!-- Product info -->
                                        <td class="p-3">
                                            <div class="flex items-start gap-3">
                                                <div class="h-12 w-12 flex-shrink-0 overflow-hidden rounded-lg border border-gray-200 bg-gray-50 dark:border-gray-700">
                                                    <img
                                                        v-if="item.image_url"
                                                        :src="item.image_url"
                                                        class="h-full w-full object-cover"
                                                        :alt="item.name"
                                                    />
                                                    <div v-else class="flex h-full w-full items-center justify-center text-[10px] text-gray-400">
                                                        -
                                                    </div>
                                                </div>

                                                <div class="flex-1">
                                                    <p class="font-bold text-gray-900 dark:text-white">@{{ item.name }}</p>
                                                    <p class="text-xs text-gray-500 font-mono">رمز SKU: @{{ item.sku }}</p>

                                                    <!-- Variants Badges -->
                                                    <div v-if="item.additional && item.additional.attributes" class="flex flex-wrap gap-1 mt-1">
                                                        <span
                                                            v-for="att in item.additional.attributes"
                                                            :key="att.option_id"
                                                            class="rounded bg-blue-100/70 px-2 py-0.5 text-[11px] font-semibold text-blue-800 dark:bg-blue-900/60 dark:text-blue-300"
                                                        >
                                                            @{{ att.attribute_name }}: @{{ att.option_label }}
                                                        </span>
                                                    </div>

                                                    <!-- Item-specific Description/Notes -->
                                                    <input
                                                        type="text"
                                                        v-model="item.description"
                                                        placeholder="أضف وصفاً مخصصاً أو مواصفات إضافية لهذا البند تظهر بالعرض..."
                                                        class="mt-1.5 w-full rounded border border-gray-200 bg-gray-50 px-2.5 py-1 text-xs focus:border-blue-500 focus:bg-white focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                                    />
                                                </div>
                                            </div>
                                        </td>

                                        <!-- Custom Price Input -->
                                        <td class="p-3 text-center">
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                v-model.number="item.custom_price"
                                                class="w-full text-center rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm font-bold text-gray-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                            />
                                            <span class="block text-[11px] text-gray-400 mt-1">
                                                السعر الأصلي: @{{ item.price }}
                                            </span>
                                        </td>

                                        <!-- Quantity with Controls -->
                                        <td class="p-3 text-center">
                                            <div class="inline-flex items-center rounded-lg border border-gray-300 dark:border-gray-700 overflow-hidden">
                                                <button
                                                    type="button"
                                                    @click="item.qty > 1 ? item.qty-- : null"
                                                    class="px-2 py-1 bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 text-xs font-bold"
                                                >-</button>
                                                <input
                                                    type="number"
                                                    min="1"
                                                    v-model.number="item.qty"
                                                    class="w-12 text-center py-1 text-xs font-bold bg-white dark:bg-gray-800 dark:text-white focus:outline-none border-none"
                                                />
                                                <button
                                                    type="button"
                                                    @click="item.qty++"
                                                    class="px-2 py-1 bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 text-xs font-bold"
                                                >+</button>
                                            </div>
                                        </td>

                                        <!-- Discount per item -->
                                        <td class="p-3 text-center">
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                v-model.number="item.discount_amount"
                                                class="w-full text-center rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                            />
                                        </td>

                                        <!-- Total -->
                                        <td class="p-3 text-center font-extrabold text-blue-600 dark:text-blue-400 text-sm">
                                            @{{ calculateRowTotal(item).toFixed(2) }}
                                        </td>

                                        <!-- Remove Item Action -->
                                        <td class="p-3 text-center">
                                            <button
                                                type="button"
                                                @click="removeItem(index)"
                                                class="flex h-8 w-8 items-center justify-center rounded-lg text-red-500 transition-colors hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40"
                                                title="حذف هذا المنتج من العرض"
                                            >
                                                <span class="icon-delete text-lg"></span>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Empty State -->
                        <div v-else class="text-center py-12 border-2 border-dashed border-gray-200 rounded-xl dark:border-gray-800">
                            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-blue-50 text-blue-600 dark:bg-blue-900/40 dark:text-blue-400 mb-3">
                                <span class="icon-cart text-3xl"></span>
                            </div>
                            <h4 class="text-base font-bold text-gray-800 dark:text-white">لم يتم إضافة أي منتجات لعرض السعر حتى الآن</h4>
                            <p class="text-xs text-gray-500 max-w-sm mx-auto mt-1">
                                استخدم شريط البحث أعلاه لإدراج المنتجات التي يرغب العميل في الحصول على عرض سعر لها.
                            </p>
                        </div>
                    </div>

                    <!-- Terms & Conditions Card -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm transition-all hover:shadow-md dark:border-gray-800 dark:bg-gray-900">
                        <div class="flex items-center gap-3 border-b border-gray-100 pb-4 mb-4 dark:border-gray-800">
                            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-amber-50 text-amber-600 dark:bg-amber-900/40 dark:text-amber-400">
                                <span class="icon-file text-2xl"></span>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 dark:text-white">
                                    الشروط والأحكام وملاحظات العرض
                                </h3>
                                <p class="text-xs text-gray-500">
                                    هذه الشروط ستظهر في وثيقة عرض السعر ومستند الـ PDF المطبوع للعميل
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    شروط وطريقة الدفع المقترحة
                                </label>
                                <textarea
                                    v-model="form.payment_terms"
                                    rows="3"
                                    placeholder="مثال: الدفع 50% مقدماً و 50% عند الاستلام / تحويل بنكي على حساب المؤسسة في بنك الكريمي..."
                                    class="w-full rounded-lg border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                ></textarea>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    شروط الشحن والتسليم
                                </label>
                                <textarea
                                    v-model="form.delivery_terms"
                                    rows="3"
                                    placeholder="مثال: التسليم خلال 48 ساعة من تاريخ اعتماد العرض، التوصيل مجاني لجميع مقرات الشركة داخل أمانة العاصمة..."
                                    class="w-full rounded-lg border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                ></textarea>
                            </div>

                            <div class="col-span-2 max-sm:col-span-1">
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                    ملاحظات ختامية أو تنبيهات إضافية
                                </label>
                                <textarea
                                    v-model="form.notes"
                                    rows="2"
                                    placeholder="أي ملاحظات عامة أخرى للعميل تظهر أسفل المستند..."
                                    class="w-full rounded-lg border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                ></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sidebar Sticky Column (Status & Calculations) -->
                <div class="flex w-[360px] flex-col gap-5 max-xl:w-full">
                    
                    <!-- Settings Card -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                        <h4 class="text-sm font-bold text-gray-900 dark:text-white border-b border-gray-100 pb-3 mb-4 dark:border-gray-800 flex items-center gap-2">
                            <span class="icon-settings text-lg text-blue-600"></span>
                            إعدادات وصلاحية العرض
                        </h4>

                        <!-- Status Select -->
                        <div class="mb-4">
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                حالة عرض السعر:
                            </label>
                            <select
                                v-model="form.status"
                                class="w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm font-semibold focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                            >
                                <option value="draft">مسودة مبدئية</option>
                                <option value="sent">مرسل للعميل</option>
                                <option value="accepted">معتمد ومقبول</option>
                                <option value="rejected">مرفوض</option>
                                <option value="expired">منتهي الصلاحية</option>
                            </select>
                        </div>

                        <!-- Valid Until -->
                        <div class="mb-4">
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                تاريخ انتهاء الصلاحية:
                            </label>
                            <input
                                type="date"
                                v-model="form.valid_until"
                                class="w-full rounded-lg border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                            />
                        </div>

                        <!-- Currency Official System (USD Only) -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                عملة عرض السعر الرسمية:
                            </label>
                            <div class="flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50/60 px-3.5 py-2.5 dark:border-emerald-900/40 dark:bg-emerald-950/20">
                                <div class="flex items-center gap-2">
                                    <span class="flex h-7 w-7 items-center justify-center rounded-md bg-emerald-600 text-xs font-extrabold text-white">
                                        $
                                    </span>
                                    <div>
                                        <span class="block text-xs font-bold text-emerald-900 dark:text-emerald-300">
                                            دولار أمريكي (USD)
                                        </span>
                                        <span class="text-[11px] text-emerald-700 dark:text-emerald-400">
                                            العملة الرسمية والأساسية المعتمدة لعروض الأسعار
                                        </span>
                                    </div>
                                </div>
                                <span class="rounded bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200 font-mono">
                                    ثابتة (USD)
                                </span>
                            </div>
                            <input type="hidden" v-model="form.currency_code" value="USD" />
                        </div>
                    </div>

                    <!-- Financial Summary Sticky Card -->
                    <div class="sticky top-4 rounded-xl border border-blue-200 bg-gradient-to-b from-white to-blue-50/40 p-5 shadow-sm dark:border-blue-900/60 dark:from-gray-900 dark:to-gray-900/90">
                        <h4 class="text-sm font-bold text-gray-900 dark:text-white border-b border-gray-200/60 pb-3 mb-4 dark:border-gray-800 flex items-center justify-between">
                            <span class="flex items-center gap-2">
                                <span class="icon-dollar text-lg text-emerald-600"></span>
                                الملخص المالي للحسابات
                            </span>
                            <span class="rounded bg-blue-100 px-2 py-0.5 text-[11px] font-bold text-blue-800 dark:bg-blue-900 dark:text-blue-200">
                                @{{ form.currency_code }}
                            </span>
                        </h4>

                        <div class="grid gap-3 text-sm">
                            <!-- Subtotal -->
                            <div class="flex items-center justify-between text-gray-600 dark:text-gray-400">
                                <span class="text-xs">المجموع الفرعي للبنود:</span>
                                <span class="font-bold text-gray-900 dark:text-white text-base">
                                    @{{ subtotal.toFixed(2) }}
                                </span>
                            </div>

                            <!-- Discount Input -->
                            <div class="flex items-center justify-between gap-2 border-t border-gray-100 pt-2 dark:border-gray-800">
                                <span class="text-xs text-gray-600 dark:text-gray-400">خصم إضافي عام:</span>
                                <div class="w-32">
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        v-model.number="form.discount_amount"
                                        placeholder="0.00"
                                        class="w-full text-end rounded-lg border border-gray-300 bg-white px-2.5 py-1 text-xs focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                    />
                                </div>
                            </div>

                            <!-- Shipping Input -->
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs text-gray-600 dark:text-gray-400">تكلفة الشحن والتوصيل:</span>
                                <div class="w-32">
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        v-model.number="form.shipping_amount"
                                        placeholder="0.00"
                                        class="w-full text-end rounded-lg border border-gray-300 bg-white px-2.5 py-1 text-xs focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                    />
                                </div>
                            </div>

                            <!-- Tax Input -->
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs text-gray-600 dark:text-gray-400">مبلغ الضريبة:</span>
                                <div class="w-32">
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        v-model.number="form.tax_amount"
                                        placeholder="0.00"
                                        class="w-full text-end rounded-lg border border-gray-300 bg-white px-2.5 py-1 text-xs focus:border-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                    />
                                </div>
                            </div>

                            <!-- Grand Total Box -->
                            <div class="mt-2 rounded-xl bg-gradient-to-r from-blue-700 to-indigo-800 p-4 text-white shadow-md">
                                <span class="text-xs font-semibold text-blue-100 block mb-1">
                                    إجمالي قيمة عرض السعر النهائي:
                                </span>
                                <div class="flex items-baseline justify-between">
                                    <span class="text-2xl font-black">
                                        @{{ grandTotal.toFixed(2) }}
                                    </span>
                                    <span class="text-xs font-bold text-blue-200">
                                        @{{ form.currency_code }}
                                    </span>
                                </div>
                            </div>

                            <!-- Submit Button -->
                            <button
                                type="submit"
                                :disabled="isSaving || form.items.length === 0"
                                class="mt-2 flex w-full items-center justify-center gap-2 rounded-xl bg-blue-600 py-3 text-sm font-bold text-white shadow-md transition-all hover:bg-blue-700 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <span v-if="isSaving" class="icon-refresh animate-spin text-lg"></span>
                                <span v-else class="icon-done text-lg"></span>
                                حفظ وتثبيت عرض السعر
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Product Catalog Browser Modal -->
            <div
                v-if="showCatalogModal"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm"
                @click.self="showCatalogModal = false"
            >
                <div class="w-full max-w-4xl max-h-[85vh] flex flex-col rounded-2xl bg-white shadow-2xl dark:bg-gray-900 border border-gray-200 dark:border-gray-800 overflow-hidden">
                    <!-- Modal Header -->
                    <div class="flex items-center justify-between border-b border-gray-100 p-5 dark:border-gray-800">
                        <div class="flex items-center gap-3">
                            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-900/40 dark:text-blue-400">
                                <span class="icon-product text-2xl"></span>
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-900 dark:text-white">كتالوج المنتجات</h3>
                                <p class="text-xs text-gray-500">اختر المنتجات لإضافتها مباشرة إلى عرض السعر</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="showCatalogModal = false"
                            class="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800"
                        >
                            <span class="icon-cancel text-xl"></span>
                        </button>
                    </div>

                    <!-- Modal Search Bar -->
                    <div class="border-b border-gray-100 bg-gray-50/60 p-4 dark:border-gray-800 dark:bg-gray-800/40">
                        <div class="relative">
                            <input
                                type="text"
                                v-model="catalogSearchQuery"
                                @input="onCatalogSearch"
                                placeholder="ابحث في الكتالوج بالاسم أو رمز الـ SKU..."
                                class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                            />
                            <div class="absolute ltr:right-3 rtl:left-3 top-3 flex items-center gap-2">
                                <span v-if="isLoadingCatalog" class="icon-refresh animate-spin text-blue-600"></span>
                                <span v-else class="icon-search text-gray-400"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Modal Body (Grid of Products) -->
                    <div class="flex-1 overflow-y-auto p-5">
                        <div v-if="isLoadingCatalog" class="py-16 text-center text-gray-500">
                            <span class="icon-refresh animate-spin text-3xl text-blue-600 block mb-3 mx-auto"></span>
                            <p class="text-sm">جاري تحميل المنتجات...</p>
                        </div>

                        <div v-else-if="catalogProducts.length === 0" class="py-16 text-center">
                            <span class="icon-search text-4xl text-gray-300 block mb-3 mx-auto"></span>
                            <p class="text-base font-bold text-gray-800 dark:text-white">لم يتم العثور على أي منتج</p>
                            <p class="text-xs text-gray-500 mt-1">جرّب كلمة بحث مختلفة</p>
                        </div>

                        <div v-else class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                            <div
                                v-for="p in catalogProducts"
                                :key="p.id"
                                class="flex flex-col justify-between rounded-xl border border-gray-200 bg-white p-3.5 shadow-sm transition-all hover:shadow-md dark:border-gray-800 dark:bg-gray-800"
                            >
                                <div>
                                    <div class="relative h-32 w-full overflow-hidden rounded-lg bg-gray-50 dark:bg-gray-700 mb-3">
                                        <img
                                            v-if="p.image_url"
                                            :src="p.image_url"
                                            class="h-full w-full object-cover"
                                            :alt="p.name"
                                        />
                                        <div v-else class="flex h-full w-full items-center justify-center text-gray-400 text-xs">
                                            بدون صورة
                                        </div>
                                    </div>
                                    <h4 class="text-xs font-bold text-gray-900 dark:text-white line-clamp-2 mb-1" :title="p.name">
                                        @{{ p.name }}
                                    </h4>
                                    <p class="font-mono text-[11px] text-gray-500">
                                        رمز: @{{ p.sku }}
                                    </p>
                                </div>

                                <div class="mt-3 pt-3 border-t border-gray-100 dark:border-gray-700 flex items-center justify-between">
                                    <span class="font-bold text-emerald-600 dark:text-emerald-400 text-xs">
                                        @{{ p.formatted_price }}
                                    </span>

                                    <!-- Add button for simple product -->
                                    <button
                                        v-if="!p.variants || p.variants.length === 0"
                                        type="button"
                                        @click="addProductToQuotation(p)"
                                        class="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-bold text-white shadow-sm hover:bg-blue-700 active:scale-95 transition-all"
                                    >
                                        <span class="icon-plus text-sm"></span>
                                        إضافة
                                    </button>

                                    <!-- For configurable -->
                                    <span v-else class="text-[11px] text-blue-600 font-bold">
                                        متعدد الخيارات
                                    </span>
                                </div>

                                <!-- Variants choices in modal -->
                                <div v-if="p.variants && p.variants.length > 0" class="mt-2 pt-2 border-t border-dashed border-gray-200 dark:border-gray-700 flex flex-wrap gap-1">
                                    <button
                                        v-for="v in p.variants"
                                        :key="v.id"
                                        type="button"
                                        @click="addVariantToQuotation(p, v)"
                                        class="rounded border border-gray-200 bg-gray-50 px-2 py-1 text-[10px] font-medium text-gray-700 hover:border-blue-500 hover:bg-blue-50 hover:text-blue-600 transition-all"
                                    >
                                        + @{{ v.name || v.sku }} (@{{ v.formatted_price }})
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Modal Footer -->
                    <div class="flex items-center justify-between border-t border-gray-100 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-800/60">
                        <span class="text-xs text-gray-500">
                            تمت إضافة <span class="font-bold text-blue-600">@{{ form.items.length }}</span> منتج إلى عرض السعر
                        </span>
                        <button
                            type="button"
                            @click="showCatalogModal = false"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-5 py-2 text-xs font-bold text-white hover:bg-blue-700"
                        >
                            تم الانتهاء والعودة للعرض
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </script>

    <script type="module">
        const initialQuotationData = @json($quotation ?? null);
        const availableCurrencies = @json($currencies ?? []);

        app.component('v-quotation-form', {
            template: '#v-quotation-form-template',

            props: {
                actionUrl: {
                    type: String,
                    required: true,
                },
                method: {
                    type: String,
                    default: 'post',
                },
                customerSearchUrl: {
                    type: String,
                    required: true,
                },
                productSearchUrl: {
                    type: String,
                    required: true,
                },
                baseCurrency: {
                    type: String,
                    default: 'USD',
                },
                initialData: {
                    type: Object,
                    default: () => initialQuotationData,
                },
            },

            data() {
                const today = new Date();
                const validDate = new Date(today);
                validDate.setDate(today.getDate() + 15);
                const formattedValidDate = validDate.toISOString().split('T')[0];

                return {
                    availableCurrenciesList: availableCurrencies,
                    previousCurrencyRate: 1,

                    customerType: 'manual',
                    customerSearchQuery: '',
                    customerSearchResults: [],
                    isSearchingCustomers: false,
                    customerDebounceTimer: null,

                    productSearchQuery: '',
                    productSearchResults: [],
                    isSearchingProducts: false,
                    productDebounceTimer: null,
                    isProductDropdownOpen: false,
                    hasSearchedProducts: false,

                    showCatalogModal: false,
                    catalogSearchQuery: '',
                    catalogProducts: [],
                    isLoadingCatalog: false,
                    catalogDebounceTimer: null,

                    isSaving: false,

                    form: {
                        customer_id: null,
                        customer_name: '',
                        customer_email: '',
                        customer_phone: '',
                        customer_company: '',
                        customer_address: '',
                        valid_until: formattedValidDate,
                        currency_code: this.baseCurrency || 'USD',
                        status: 'draft',
                        shipping_amount: 0,
                        discount_amount: 0,
                        tax_amount: 0,
                        notes: '',
                        payment_terms: '',
                        delivery_terms: '',
                        items: [],
                    },
                };
            },

            computed: {
                subtotal() {
                    return this.form.items.reduce((sum, item) => {
                        return sum + this.calculateRowTotal(item);
                    }, 0);
                },

                grandTotal() {
                    const total = this.subtotal
                        - (parseFloat(this.form.discount_amount) || 0)
                        + (parseFloat(this.form.shipping_amount) || 0)
                        + (parseFloat(this.form.tax_amount) || 0);

                    return total > 0 ? total : 0;
                },
            },

            mounted() {
                const data = this.initialData || initialQuotationData;
                if (data) {
                    this.populateInitialData(data);
                }
                this.previousCurrencyRate = this.getCurrentCurrencyRate();
            },

            methods: {
                getCurrentCurrencyRate() {
                    const found = this.availableCurrenciesList.find(c => c.code === this.form.currency_code);
                    return found ? (parseFloat(found.rate) || 1) : 1;
                },

                onCurrencyChange() {
                    const newRate = this.getCurrentCurrencyRate();
                    const prevRate = this.previousCurrencyRate || 1;

                    if (newRate === prevRate) {
                        return;
                    }

                    this.form.items.forEach(item => {
                        const basePrice = item.base_price !== undefined ? parseFloat(item.base_price) : (parseFloat(item.custom_price || 0) / prevRate);
                        item.base_price = basePrice;
                        item.price = Math.round(basePrice * newRate * 100) / 100;
                        item.custom_price = Math.round(basePrice * newRate * 100) / 100;
                    });

                    this.previousCurrencyRate = newRate;
                    this.$emitter.emit('add-flash', {
                        type: 'info',
                        message: 'تم تحويل أسعار البنود تلقائياً وفقاً لسعر صرف العملة المحددة (' + this.form.currency_code + ')'
                    });
                },

                switchCustomerType(type) {
                    this.customerType = type;
                    if (type === 'manual') {
                        this.form.customer_id = null;
                        this.customerSearchQuery = '';
                        this.customerSearchResults = [];
                    }
                },

                populateInitialData(data = null) {
                    const d = data || this.initialData || initialQuotationData;
                    if (!d) {
                        return;
                    }
                    this.form.customer_id = d.customer_id || null;
                    this.form.customer_name = d.customer_name || '';
                    this.form.customer_email = d.customer_email || '';
                    this.form.customer_phone = d.customer_phone || '';
                    this.form.customer_company = d.customer_company || '';
                    this.form.customer_address = d.customer_address || '';
                    this.form.valid_until = d.valid_until ? d.valid_until.split('T')[0] : '';
                    this.form.currency_code = d.currency_code || this.baseCurrency;
                    this.form.status = d.status || 'draft';
                    this.form.shipping_amount = parseFloat(d.shipping_amount) || 0;
                    this.form.discount_amount = parseFloat(d.discount_amount) || 0;
                    this.form.tax_amount = parseFloat(d.tax_amount) || 0;
                    this.form.notes = d.notes || '';
                    this.form.payment_terms = d.payment_terms || '';
                    this.form.delivery_terms = d.delivery_terms || '';

                    if (d.customer_id) {
                        this.customerType = 'registered';
                        this.customerSearchQuery = d.customer_name || '';
                    }

                    if (Array.isArray(d.items)) {
                        const qRate = parseFloat(d.currency_rate) || 1;
                        this.form.items = d.items.map(item => {
                            const customPrice = parseFloat(item.custom_price) || parseFloat(item.price) || 0;
                            const basePrice = item.base_custom_price !== undefined 
                                ? parseFloat(item.base_custom_price) 
                                : (item.base_price !== undefined ? parseFloat(item.base_price) : (customPrice / qRate));

                            return {
                                product_id: item.product_id,
                                sku: item.sku,
                                name: item.name,
                                description: item.description || '',
                                image_url: item.image_url || '',
                                base_price: basePrice,
                                price: parseFloat(item.price) || customPrice,
                                custom_price: customPrice,
                                qty: parseInt(item.qty) || 1,
                                discount_amount: parseFloat(item.discount_amount) || 0,
                                additional: item.additional || {},
                            };
                        });
                    }
                },

                onCustomerSearch() {
                    clearTimeout(this.customerDebounceTimer);

                    if (!this.customerSearchQuery || this.customerSearchQuery.trim().length < 2) {
                        this.customerSearchResults = [];
                        return;
                    }

                    this.customerDebounceTimer = setTimeout(() => {
                        this.isSearchingCustomers = true;
                        this.$axios.get(this.customerSearchUrl, {
                            params: { query: this.customerSearchQuery }
                        })
                        .then(res => {
                            this.customerSearchResults = res.data;
                        })
                        .catch(() => {})
                        .finally(() => {
                            this.isSearchingCustomers = false;
                        });
                    }, 300);
                },

                selectCustomer(c) {
                    this.form.customer_id = c.id;
                    this.form.customer_name = c.name;
                    this.form.customer_email = c.email || '';
                    this.form.customer_phone = c.phone || '';
                    this.form.customer_company = c.company || '';
                    this.form.customer_address = c.address || '';
                    this.customerSearchResults = [];
                    this.customerSearchQuery = c.name;
                    this.$emitter.emit('add-flash', { type: 'success', message: 'تم استدعاء بيانات العميل: ' + c.name });
                },

                onProductFocus() {
                    this.isProductDropdownOpen = true;
                    if (this.productSearchResults.length === 0) {
                        this.fetchProducts(this.productSearchQuery);
                    }
                },

                clearProductSearch() {
                    this.productSearchQuery = '';
                    this.fetchProducts('');
                },

                onProductSearch() {
                    clearTimeout(this.productDebounceTimer);
                    this.isProductDropdownOpen = true;

                    this.productDebounceTimer = setTimeout(() => {
                        this.fetchProducts(this.productSearchQuery);
                    }, 250);
                },

                fetchProducts(query) {
                    this.isSearchingProducts = true;
                    this.hasSearchedProducts = true;

                    this.$axios.get(this.productSearchUrl, {
                        params: { query: (query || '').trim() }
                    })
                    .then(res => {
                        this.productSearchResults = res.data || [];
                    })
                    .catch(err => {
                        console.error('Failed to search products:', err);
                        this.productSearchResults = [];
                    })
                    .finally(() => {
                        this.isSearchingProducts = false;
                    });
                },

                openCatalogModal() {
                    this.showCatalogModal = true;
                    this.isProductDropdownOpen = false;
                    if (this.catalogProducts.length === 0) {
                        this.fetchCatalogProducts('');
                    }
                },

                onCatalogSearch() {
                    clearTimeout(this.catalogDebounceTimer);
                    this.catalogDebounceTimer = setTimeout(() => {
                        this.fetchCatalogProducts(this.catalogSearchQuery);
                    }, 250);
                },

                fetchCatalogProducts(query) {
                    this.isLoadingCatalog = true;
                    this.$axios.get(this.productSearchUrl, {
                        params: { query: (query || '').trim() }
                    })
                    .then(res => {
                        this.catalogProducts = res.data || [];
                    })
                    .catch(err => {
                        console.error('Failed to load catalog:', err);
                        this.catalogProducts = [];
                    })
                    .finally(() => {
                        this.isLoadingCatalog = false;
                    });
                },

                addProductToQuotation(product) {
                    const rate = this.getCurrentCurrencyRate();
                    const basePrice = parseFloat(product.price) || 0;
                    const convertedPrice = Math.round(basePrice * rate * 100) / 100;

                    this.form.items.push({
                        product_id: product.id,
                        sku: product.sku,
                        name: product.name,
                        description: '',
                        image_url: product.image_url || '',
                        base_price: basePrice,
                        price: convertedPrice,
                        custom_price: convertedPrice,
                        qty: 1,
                        discount_amount: 0,
                        additional: {},
                    });

                    this.productSearchQuery = '';
                    this.productSearchResults = [];
                    this.$emitter.emit('add-flash', { type: 'success', message: 'تمت إضافة المنتج بنجاح: ' + product.name });
                },

                addVariantToQuotation(parentProduct, variant) {
                    const rate = this.getCurrentCurrencyRate();
                    const basePrice = parseFloat(variant.price) || 0;
                    const convertedPrice = Math.round(basePrice * rate * 100) / 100;

                    this.form.items.push({
                        product_id: variant.id,
                        sku: variant.sku,
                        name: parentProduct.name + ' (' + (variant.name || variant.sku) + ')',
                        description: '',
                        image_url: variant.image_url || parentProduct.image_url || '',
                        base_price: basePrice,
                        price: convertedPrice,
                        custom_price: convertedPrice,
                        qty: 1,
                        discount_amount: 0,
                        additional: {
                            attributes: variant.attributes || []
                        },
                    });

                    this.productSearchQuery = '';
                    this.productSearchResults = [];
                    this.$emitter.emit('add-flash', { type: 'success', message: 'تمت إضافة المتغير المحدد إلى عرض السعر.' });
                },

                removeItem(index) {
                    this.form.items.splice(index, 1);
                    this.$emitter.emit('add-flash', { type: 'warning', message: 'تمت إزالة المنتج من العرض.' });
                },

                calculateRowTotal(item) {
                    const price = parseFloat(item.custom_price) || 0;
                    const qty = parseInt(item.qty) || 1;
                    const discount = parseFloat(item.discount_amount) || 0;
                    const total = (price * qty) - discount;
                    return total > 0 ? total : 0;
                },

                saveQuotation() {
                    if (!this.form.customer_name || !this.form.customer_name.trim()) {
                        this.$emitter.emit('add-flash', { type: 'error', message: 'يرجى إدخال اسم العميل أو الجهة أولاً.' });
                        return;
                    }

                    if (this.form.items.length === 0) {
                        this.$emitter.emit('add-flash', { type: 'error', message: 'يرجى إضافة منتج واحد على الأقل إلى عرض السعر.' });
                        return;
                    }

                    this.isSaving = true;

                    const payload = {
                        ...this.form,
                        sub_total: this.subtotal,
                        subtotal: this.subtotal,
                        grand_total: this.grandTotal,
                    };

                    const request = this.method.toLowerCase() === 'put'
                        ? this.$axios.put(this.actionUrl, payload)
                        : this.$axios.post(this.actionUrl, payload);

                    request
                        .then(res => {
                            this.isSaving = false;
                            this.$emitter.emit('add-flash', { type: 'success', message: res.data.message || 'تم حفظ عرض السعر بنجاح.' });
                            if (res.data && res.data.redirect_url) {
                                window.location.href = res.data.redirect_url;
                            } else {
                                window.location.href = "{{ route('admin.sales.quotations.index') }}";
                            }
                        })
                        .catch(err => {
                            this.isSaving = false;
                            let msg = 'حدث خطأ أثناء حفظ عرض السعر.';
                            if (err.response?.data?.errors) {
                                const errors = Object.values(err.response.data.errors).flat();
                                if (errors.length > 0) {
                                    msg = errors.join(' - ');
                                }
                            } else if (err.response?.data?.message) {
                                msg = err.response.data.message;
                            }
                            this.$emitter.emit('add-flash', { type: 'error', message: msg });
                        });
                },
            },
        });
    </script>
@endPushOnce
