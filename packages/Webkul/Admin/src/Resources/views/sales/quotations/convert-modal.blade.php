<!-- Quotation Convert to Order Modal Component -->
<v-quotation-convert-modal></v-quotation-convert-modal>

@pushOnce('scripts')
    <script type="text/x-template" id="v-quotation-convert-modal-template">
        <teleport to="body">
            <div v-if="isOpen" dir="rtl" class="relative">
                <!-- Modal Backdrop -->
                <div 
                    class="fixed inset-0 z-[10001] bg-gray-950/70 backdrop-blur-sm transition-opacity" 
                    @click="closeModal"
                ></div>

                <!-- Modal Container -->
                <div class="fixed inset-0 z-[10002] overflow-y-auto p-4 sm:p-6 flex items-start sm:items-center justify-center">
                    
                    <!-- Modal Content Card -->
                    <div class="relative my-auto w-full max-w-2xl lg:max-w-3xl overflow-hidden rounded-2xl bg-white shadow-2xl dark:bg-gray-900 border border-gray-200 dark:border-gray-800 transition-all max-h-[92vh] flex flex-col z-10">
                        
                        <!-- Modal Header -->
                        <div style="background: linear-gradient(135deg, #059669 0%, #0d9488 100%); color: #ffffff;" class="flex-shrink-0 flex items-center justify-between border-b border-gray-100 px-6 py-4 text-white dark:border-gray-800">
                            <div class="flex items-center gap-3">
                                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/20 backdrop-blur-sm text-white">
                                    <span class="icon-cart text-2xl"></span>
                                </div>
                                <div>
                                    <h3 class="text-base font-bold">
                                        تحويل عرض السعر إلى طلب مبيعات رسمي
                                    </h3>
                                    <p class="text-xs text-emerald-100 mt-0.5 flex items-center gap-2">
                                        <span>عرض السعر رقم: <strong class="font-mono" dir="ltr">#@{{ quotation?.quotation_number }}</strong></span>
                                        <span>•</span>
                                        <span>الإجمالي: <strong class="text-white">@{{ quotation?.formatted_total }}</strong></span>
                                    </p>
                                </div>
                            </div>

                            <button
                                type="button"
                                @click="closeModal"
                                class="rounded-lg p-1.5 text-white/80 hover:bg-white/10 hover:text-white transition-colors cursor-pointer"
                            >
                                <span class="icon-cancel text-xl"></span>
                            </button>
                        </div>

                        <!-- Modal Body (Scrollable) -->
                        <div class="flex-1 overflow-y-auto p-6 space-y-6">
                            <!-- Loading State -->
                            <div v-if="isLoading" class="py-16 text-center text-gray-500">
                                <span class="icon-refresh animate-spin text-3xl text-emerald-600 block mb-2 mx-auto"></span>
                                <p class="text-sm font-bold text-gray-700 dark:text-gray-300">جاري استدعاء بيانات العميل وطرق الشحن والدفع...</p>
                            </div>

                            <!-- Conversion Form -->
                            <div v-else class="space-y-6">
                                
                                <!-- Step 1: Customer Overview Card -->
                                <div class="rounded-xl border border-gray-200 bg-gray-50/80 p-4 dark:border-gray-800 dark:bg-gray-800/40">
                                    <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-blue-100 font-bold text-blue-700 dark:bg-blue-900 dark:text-blue-200 text-sm">
                                                @{{ (quotation?.customer_name || 'ع').charAt(0) }}
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-sm font-bold text-gray-900 dark:text-white truncate">@{{ quotation?.customer_name }}</p>
                                                <p class="text-xs text-gray-500 font-mono flex items-center gap-2 mt-0.5">
                                                    <span v-if="quotation?.customer_phone">@{{ quotation?.customer_phone }}</span>
                                                    <span v-if="quotation?.customer_phone && quotation?.customer_email">•</span>
                                                    <span v-if="quotation?.customer_email" class="truncate">@{{ quotation?.customer_email }}</span>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="flex-shrink-0">
                                            <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200">
                                                @{{ quotation?.items_count }} منتجات (@{{ quotation?.total_qty }} قطعة)
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Step 2: Shipping & Delivery Address Selection -->
                                <div>
                                    <div class="flex items-center justify-between mb-3">
                                        <label class="text-sm font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                            <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-600 text-[10px] font-extrabold text-white">1</span>
                                            بيانات المستلم وعنوان التوصيل
                                        </label>
                                        
                                        <span v-if="customerAddresses.length > 0" class="text-xs text-gray-500">
                                            اختر من العناوين المحفوظة أو أدخل التفاصيل أدناه
                                        </span>
                                    </div>

                                    <!-- Registered Addresses Quick Selection Pills -->
                                    <div v-if="customerAddresses.length > 0" class="grid grid-cols-2 gap-3 mb-4 max-sm:grid-cols-1">
                                        <div
                                            v-for="addr in customerAddresses"
                                            :key="addr.id"
                                            @click="selectCustomerAddress(addr)"
                                            :class="selectedAddressId === addr.id ? 'border-emerald-500 bg-emerald-50/50 ring-2 ring-emerald-500/20 dark:bg-emerald-950/20' : 'border-gray-200 hover:border-gray-300 dark:border-gray-800'"
                                            class="cursor-pointer rounded-xl border p-3.5 transition-all text-xs relative"
                                        >
                                            <div class="flex items-center justify-between mb-1">
                                                <span class="font-bold text-gray-900 dark:text-white">@{{ addr.name }}</span>
                                                <span v-if="addr.is_default" class="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] text-gray-600 dark:bg-gray-800 dark:text-gray-300">العنوان الرئيسي</span>
                                            </div>
                                            <p class="text-gray-600 dark:text-gray-300 line-clamp-1">@{{ addr.address1 }}</p>
                                            <p class="text-gray-400 font-mono mt-1">@{{ addr.phone }} - @{{ addr.city }}</p>
                                        </div>
                                    </div>

                                    <!-- Address Input Form Grid -->
                                    <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1 rounded-xl border border-gray-200/90 p-4 bg-gray-50/30 dark:border-gray-800 dark:bg-gray-800/30">
                                        <div>
                                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                                اسم المستلم الأول <span class="text-red-500">*</span>
                                            </label>
                                            <input
                                                type="text"
                                                v-model="form.shipping_address.first_name"
                                                required
                                                placeholder="الاسم الأول"
                                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs focus:border-emerald-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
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
                                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs focus:border-emerald-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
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
                                                class="w-full text-end font-mono rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs focus:border-emerald-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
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
                                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs focus:border-emerald-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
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
                                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs focus:border-emerald-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                            />
                                        </div>

                                        <div class="col-span-2 max-sm:col-span-1">
                                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">
                                                اسم الشركة / المؤسسة (اختياري)
                                            </label>
                                            <input
                                                type="text"
                                                v-model="form.shipping_address.company_name"
                                                placeholder="اسم المؤسسة أو الشركة"
                                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs focus:border-emerald-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <!-- Step 3: Shipping Method Selection -->
                                <div>
                                    <label class="text-sm font-bold text-gray-900 dark:text-white flex items-center gap-2 mb-3">
                                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-600 text-[10px] font-extrabold text-white">2</span>
                                        طريقة الشحن والتوصيل
                                    </label>

                                    <div class="grid grid-cols-2 gap-3.5 max-sm:grid-cols-1">
                                        <div
                                            v-for="sm in shippingMethods"
                                            :key="sm.code"
                                            @click="selectShippingMethod(sm)"
                                            :class="form.shipping_method === sm.code ? 'border-emerald-500 bg-emerald-50/60 ring-2 ring-emerald-500/20 dark:bg-emerald-950/20' : 'border-gray-200 hover:border-gray-300 dark:border-gray-800 bg-white dark:bg-gray-800'"
                                            class="cursor-pointer rounded-xl border p-4 transition-all relative flex flex-col justify-between"
                                        >
                                            <div>
                                                <div class="flex items-center justify-between mb-1.5">
                                                    <div class="flex items-center gap-2">
                                                        <span class="icon-truck text-lg text-emerald-600"></span>
                                                        <span class="text-xs font-bold text-gray-900 dark:text-white">@{{ sm.title }}</span>
                                                    </div>
                                                    <span 
                                                        :class="sm.rate > 0 ? 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200'"
                                                        class="rounded-md px-2 py-0.5 text-[11px] font-bold font-mono"
                                                    >
                                                        @{{ sm.rate > 0 ? '$' + sm.rate.toFixed(2) : 'مجاني' }}
                                                    </span>
                                                </div>
                                                <p class="text-[11px] text-gray-500 leading-relaxed">@{{ sm.description }}</p>
                                            </div>
                                            
                                            <!-- Selected Indicator Badge -->
                                            <div v-if="form.shipping_method === sm.code" class="mt-2 flex items-center gap-1 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">
                                                <span class="icon-done text-xs"></span>
                                                <span>محدد للتطبيق</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Step 4: Payment Method Selection -->
                                <div>
                                    <label class="text-sm font-bold text-gray-900 dark:text-white flex items-center gap-2 mb-3">
                                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-600 text-[10px] font-extrabold text-white">3</span>
                                        طريقة الدفع المعتمدة
                                    </label>

                                    <div class="grid grid-cols-2 gap-3.5 max-sm:grid-cols-1">
                                        <div
                                            v-for="pm in paymentMethods"
                                            :key="pm.method"
                                            @click="selectPaymentMethod(pm)"
                                            :class="form.payment_method === pm.method ? 'border-emerald-500 bg-emerald-50/60 ring-2 ring-emerald-500/20 dark:bg-emerald-950/20' : 'border-gray-200 hover:border-gray-300 dark:border-gray-800 bg-white dark:bg-gray-800'"
                                            class="cursor-pointer rounded-xl border p-4 transition-all relative flex flex-col justify-between"
                                        >
                                            <div>
                                                <div class="flex items-center gap-2 mb-1.5">
                                                    <span class="icon-dollar text-lg text-emerald-600"></span>
                                                    <span class="text-xs font-bold text-gray-900 dark:text-white">@{{ pm.method_title }}</span>
                                                </div>
                                                <p class="text-[11px] text-gray-500 leading-relaxed">@{{ pm.description }}</p>
                                            </div>

                                            <!-- Selected Indicator Badge -->
                                            <div v-if="form.payment_method === pm.method" class="mt-2 flex items-center gap-1 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">
                                                <span class="icon-done text-xs"></span>
                                                <span>محدد للتطبيق</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Modal Footer Actions -->
                        <div class="flex-shrink-0 flex items-center justify-between border-t border-gray-100 bg-gray-50/90 px-6 py-4 dark:border-gray-800 dark:bg-gray-800/60">
                            <button
                                type="button"
                                @click="closeModal"
                                class="transparent-button rounded-xl px-4 py-2 text-xs font-bold text-gray-600 hover:bg-gray-200 dark:text-gray-300 dark:hover:bg-gray-700 cursor-pointer"
                            >
                                إلغاء التراجع
                            </button>

                            <button
                                type="button"
                                @click="submitConversion"
                                :disabled="isSubmitting || isLoading"
                                style="background: linear-gradient(135deg, #059669 0%, #0d9488 100%); color: #ffffff;"
                                class="inline-flex items-center gap-2 rounded-xl px-6 py-2.5 text-xs font-bold text-white shadow-md transition-all hover:opacity-95 active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <span v-if="isSubmitting" class="icon-refresh animate-spin text-sm"></span>
                                <span v-else class="icon-done text-sm"></span>
                                تأكيد إنشاء طلب المبيعات الرسمي
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </teleport>
    </script>

    <script type="module">
        app.component('v-quotation-convert-modal', {
            template: '#v-quotation-convert-modal-template',

            data() {
                return {
                    isOpen: false,
                    isLoading: false,
                    isSubmitting: false,
                    quotationId: null,
                    quotation: null,
                    customerAddresses: [],
                    shippingMethods: [],
                    paymentMethods: [],
                    selectedAddressId: null,

                    form: {
                        shipping_method: 'homedelivery_flatrate',
                        shipping_method_title: 'التوصيل للعنوان / المنزل',
                        shipping_amount: 0,
                        payment_method: 'cashondelivery',
                        payment_method_title: 'الدفع عند الاستلام',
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

            mounted() {
                this.$emitter.on('open-quotation-convert-modal', (id) => {
                    const convertUrl = "{{ route('admin.sales.quotations.convert', ':id') }}".replace(':id', id);
                    window.location.href = convertUrl;
                });
            },

            methods: {
                closeModal() {
                    this.isOpen = false;
                },

                loadConversionData(id) {
                    this.isLoading = true;
                    const url = "{{ route('admin.sales.quotations.conversion_data', ':id') }}".replace(':id', id);

                    this.$axios.get(url)
                        .then(res => {
                            const data = res.data;
                            this.quotation = data.quotation;
                            this.customerAddresses = data.addresses || [];
                            this.shippingMethods = data.shipping_methods || [];
                            this.paymentMethods = data.payment_methods || [];

                            if (data.default_address) {
                                this.form.shipping_address = { ...data.default_address };
                            }

                            if (this.customerAddresses.length > 0) {
                                const defaultAddr = this.customerAddresses.find(a => a.is_default) || this.customerAddresses[0];
                                this.selectCustomerAddress(defaultAddr);
                            }

                            if (this.shippingMethods.length > 0) {
                                this.selectShippingMethod(this.shippingMethods[0]);
                            }

                            if (this.paymentMethods.length > 0) {
                                this.selectPaymentMethod(this.paymentMethods[0]);
                            }
                        })
                        .catch(err => {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: err.response?.data?.message || 'تعذر استدعاء بيانات تحويل عرض السعر.',
                            });
                            this.closeModal();
                        })
                        .finally(() => {
                            this.isLoading = false;
                        });
                },

                selectCustomerAddress(addr) {
                    this.selectedAddressId = addr.id;
                    this.form.shipping_address = {
                        first_name: addr.first_name,
                        last_name: addr.last_name || '-',
                        phone: addr.phone || '',
                        email: this.quotation?.customer_email || 'guest@higest.store',
                        company_name: addr.company_name || '',
                        address1: addr.address1 || '',
                        city: addr.city || 'صنعاء',
                        state: addr.state || 'صنعاء',
                        country: addr.country || 'YE',
                        postcode: addr.postcode || '00000',
                    };
                },

                selectShippingMethod(sm) {
                    this.form.shipping_method = sm.code;
                    this.form.shipping_method_title = sm.title;
                    this.form.shipping_amount = sm.rate || 0;
                },

                selectPaymentMethod(pm) {
                    this.form.payment_method = pm.method;
                    this.form.payment_method_title = pm.method_title;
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
                    const postUrl = "{{ route('admin.sales.quotations.convert_to_order', ':id') }}".replace(':id', this.quotationId);

                    this.$axios.post(postUrl, this.form)
                        .then(res => {
                            this.$emitter.emit('add-flash', {
                                type: 'success',
                                message: res.data.message || 'تم تحويل عرض السعر إلى طلب مبيعات بنجاح.',
                            });
                            this.closeModal();
                            if (res.data?.redirect_url) {
                                window.location.href = res.data.redirect_url;
                            } else {
                                window.location.reload();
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
