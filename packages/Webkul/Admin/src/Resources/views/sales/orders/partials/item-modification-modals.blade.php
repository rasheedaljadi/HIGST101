<v-order-item-modification></v-order-item-modification>

@pushOnce('scripts')
    <script type="text/x-template" id="v-order-item-modification-template">
        <div>
            <!-- Native Admin Cancel Item Modal -->
            <x-admin::modal ref="cancelItemModal">
                <x-slot:header>
                    <p class="text-lg font-bold text-gray-800 dark:text-white">
                        إلغاء منتج من الطلب
                    </p>
                </x-slot>

                <x-slot:content>
                    <div class="space-y-4 py-2 text-sm">
                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-800 dark:bg-gray-950">
                            <p class="font-semibold text-gray-800 dark:text-white">@{{ cancelModal.itemName }}</p>
                            <p class="mt-1 text-gray-600 dark:text-gray-300">
                                القيمة الصافية للمنتج: <span class="font-bold">@{{ cancelModal.formattedTotal }}</span>
                            </p>
                            <p
                                v-if="cancelModal.refundsToWallet"
                                class="mt-1 text-xs font-medium"
                                style="color: #059669;"
                            >
                                سيتم إرجاع قيمة المنتج تلقائياً إلى محفظة العميل (تبقى رسوم الشحن كما هي).
                            </p>
                            <p
                                v-else
                                class="mt-1 text-xs font-medium"
                                style="color: #d97706;"
                            >
                                سيتم خصم قيمة المنتج من إجمالي الطلب (الدفع عند الاستلام - تبقى رسوم الشحن كما هي).
                            </p>
                        </div>

                        <div>
                            <label class="mb-1.5 block font-semibold text-gray-700 dark:text-gray-200">
                                سبب الإلغاء <span style="color: #dc2626;">*</span>
                            </label>
                            <textarea
                                v-model="cancelModal.reason"
                                rows="3"
                                class="w-full rounded-md border px-3 py-2 text-sm text-gray-600 transition-all hover:border-gray-400 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                                placeholder="مثال: نفاد الكمية لدى المورد أو بناءً على طلب العميل..."
                            ></textarea>
                        </div>

                        <p v-if="cancelModal.error" class="text-xs font-medium" style="color: #dc2626;">
                            @{{ cancelModal.error }}
                        </p>
                    </div>
                </x-slot>

                <x-slot:footer>
                    <div class="flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            class="secondary-button"
                            :disabled="cancelModal.submitting"
                            @click="closeCancelModal"
                        >
                            تراجع
                        </button>
                        <button
                            type="button"
                            class="primary-button"
                            style="background-color: #dc2626; border-color: #dc2626; color: #ffffff;"
                            :disabled="cancelModal.submitting"
                            @click="submitCancel"
                        >
                            @{{ cancelModal.submitting ? 'جاري الإلغاء...' : 'تأكيد إلغاء المنتج' }}
                        </button>
                    </div>
                </x-slot>
            </x-admin::modal>

            <!-- Native Admin Replace Item Modal -->
            <x-admin::modal ref="replaceItemModal">
                <x-slot:header>
                    <div>
                        <p class="text-lg font-bold text-gray-800 dark:text-white">
                            تغيير / استبدال المنتج
                        </p>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            المنتج الحالي: @{{ replaceModal.itemName }} | الحد الأقصى: @{{ replaceModal.formattedMaxPaid }}
                        </p>
                    </div>
                </x-slot>

                <x-slot:content>
                    <div class="space-y-3 py-1">
                        <!-- Tabs -->
                        <div class="flex gap-4 border-b border-gray-200 dark:border-gray-800">
                            <button
                                type="button"
                                class="border-b-2 pb-2 text-sm font-semibold transition-colors"
                                :style="replaceModal.tab === 'variants' ? 'border-color: #2563eb; color: #2563eb;' : 'border-color: transparent; color: #6b7280;'"
                                @click="replaceModal.tab = 'variants'"
                            >
                                متغيرات نفس المنتج (@{{ replaceModal.sameProductVariants.length }})
                            </button>
                            <button
                                type="button"
                                class="border-b-2 pb-2 text-sm font-semibold transition-colors"
                                :style="replaceModal.tab === 'category' ? 'border-color: #2563eb; color: #2563eb;' : 'border-color: transparent; color: #6b7280;'"
                                @click="replaceModal.tab = 'category'"
                            >
                                منتجات من نفس الفئة (@{{ replaceModal.sameCategoryProducts.length }})
                            </button>
                        </div>

                        <div v-if="replaceModal.tab === 'category'">
                            <input
                                type="text"
                                v-model="replaceModal.search"
                                @input="debouncedLoadOptions"
                                class="w-full rounded-md border px-3 py-2 text-sm text-gray-600 transition-all hover:border-gray-400 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                                placeholder="ابحث بالاسم أو SKU داخل نفس الفئة..."
                            />
                        </div>

                        <div style="max-height: 320px; overflow-y: auto;" class="space-y-2.5">
                            <div v-if="replaceModal.loading" class="py-8 text-center text-sm text-gray-500">
                                جاري تحميل الخيارات المتاحة...
                            </div>

                            <div v-else-if="replaceModal.tab === 'variants'">
                                <div v-if="!replaceModal.sameProductVariants.length" class="py-6 text-center text-sm text-gray-500">
                                    لا توجد متغيرات بديلة متاحة لهذا المنتج. يمكنك الاختيار من تبويب "منتجات من نفس الفئة".
                                </div>

                                <div class="grid gap-2.5">
                                    <label
                                        v-for="variant in replaceModal.sameProductVariants"
                                        :key="variant.id"
                                        class="flex items-center justify-between rounded-lg border p-2.5 transition-all dark:border-gray-800"
                                        :style="variant.exceeds_paid_limit ? 'opacity: 0.55; cursor: not-allowed;' : (replaceModal.selectedProductId === variant.id ? 'border-color: #2563eb; background-color: rgba(37, 99, 235, 0.06); cursor: pointer;' : 'cursor: pointer;')"
                                    >
                                        <div class="flex items-center gap-2.5">
                                            <input
                                                type="radio"
                                                name="replacement_product"
                                                :value="variant.id"
                                                :disabled="variant.exceeds_paid_limit"
                                                v-model="replaceModal.selectedProductId"
                                                @change="selectOption(variant)"
                                            />
                                            <img
                                                v-if="variant.image_url"
                                                :src="variant.image_url"
                                                class="h-10 w-10 rounded object-cover"
                                            />
                                            <div>
                                                <p class="text-sm font-semibold text-gray-800 dark:text-white">@{{ variant.name }}</p>
                                                <p v-if="variant.attributes_label" class="text-xs font-medium" style="color: #2563eb;">
                                                    @{{ variant.attributes_label }}
                                                </p>
                                                <p class="text-xs text-gray-500">SKU: @{{ variant.sku }}</p>
                                            </div>
                                        </div>
                                        <div class="text-left">
                                            <p class="text-sm font-bold text-gray-800 dark:text-white">@{{ variant.formatted_total_price }}</p>
                                            <p v-if="variant.exceeds_paid_limit" class="text-xs font-medium" style="color: #dc2626;">
                                                أغلى من المدفوع
                                            </p>
                                            <p v-else-if="variant.price_diff > 0.0001" class="text-xs font-medium" style="color: #059669;">
                                                فارق مسترد: @{{ variant.formatted_price_diff }}
                                            </p>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <div v-else>
                                <div v-if="!replaceModal.sameCategoryProducts.length" class="py-6 text-center text-sm text-gray-500">
                                    لا توجد منتجات بديلة متاحة في نفس الفئة.
                                </div>

                                <div class="grid gap-2.5">
                                    <div
                                        v-for="prod in replaceModal.sameCategoryProducts"
                                        :key="prod.id"
                                        class="rounded-lg border border-gray-200 p-2.5 dark:border-gray-800"
                                    >
                                        <!-- Simple product -->
                                        <label
                                            v-if="prod.type !== 'configurable'"
                                            class="flex items-center justify-between"
                                            :style="prod.exceeds_paid_limit ? 'opacity: 0.55; cursor: not-allowed;' : 'cursor: pointer;'"
                                        >
                                            <div class="flex items-center gap-2.5">
                                                <input
                                                    type="radio"
                                                    name="replacement_product"
                                                    :value="prod.id"
                                                    :disabled="prod.exceeds_paid_limit"
                                                    v-model="replaceModal.selectedProductId"
                                                    @change="selectOption(prod)"
                                                />
                                                <img
                                                    v-if="prod.image_url"
                                                    :src="prod.image_url"
                                                    class="h-10 w-10 rounded object-cover"
                                                />
                                                <div>
                                                    <p class="text-sm font-semibold text-gray-800 dark:text-white">@{{ prod.name }}</p>
                                                    <p class="text-xs text-gray-500">SKU: @{{ prod.sku }}</p>
                                                </div>
                                            </div>
                                            <div class="text-left">
                                                <p class="text-sm font-bold text-gray-800 dark:text-white">@{{ prod.formatted_total_price }}</p>
                                                <p v-if="prod.exceeds_paid_limit" class="text-xs font-medium" style="color: #dc2626;">
                                                    أغلى من المدفوع
                                                </p>
                                                <p v-else-if="prod.price_diff > 0.0001" class="text-xs font-medium" style="color: #059669;">
                                                    فارق مسترد: @{{ prod.formatted_price_diff }}
                                                </p>
                                            </div>
                                        </label>

                                        <!-- Configurable product with variants -->
                                        <div v-else>
                                            <div class="mb-2 flex items-center gap-2.5">
                                                <img
                                                    v-if="prod.image_url"
                                                    :src="prod.image_url"
                                                    class="h-9 w-9 rounded object-cover"
                                                />
                                                <div>
                                                    <p class="text-sm font-semibold text-gray-800 dark:text-white">@{{ prod.name }}</p>
                                                    <p class="text-xs text-gray-500">منتج متعدد المتغيرات - اختر السمة:</p>
                                                </div>
                                            </div>

                                            <div class="mr-4 grid gap-1.5 border-r-2 border-gray-200 pr-2.5 dark:border-gray-700">
                                                <label
                                                    v-for="v in prod.variants"
                                                    :key="v.id"
                                                    class="flex items-center justify-between rounded border p-2 text-xs dark:border-gray-800"
                                                    :style="v.exceeds_paid_limit ? 'opacity: 0.55; cursor: not-allowed;' : (replaceModal.selectedProductId === v.id ? 'border-color: #2563eb; background-color: rgba(37, 99, 235, 0.06); cursor: pointer;' : 'cursor: pointer;')"
                                                >
                                                    <div class="flex items-center gap-2">
                                                        <input
                                                            type="radio"
                                                            name="replacement_product"
                                                            :value="v.id"
                                                            :disabled="v.exceeds_paid_limit"
                                                            v-model="replaceModal.selectedProductId"
                                                            @change="selectOption(v)"
                                                        />
                                                        <span class="font-medium text-gray-800 dark:text-white">@{{ v.attributes_label || v.name }}</span>
                                                        <span class="text-gray-400">(@{{ v.sku }})</span>
                                                    </div>
                                                    <div>
                                                        <span class="font-bold text-gray-800 dark:text-white">@{{ v.formatted_total_price }}</span>
                                                        <span v-if="v.exceeds_paid_limit" class="mr-2" style="color: #dc2626;">أغلى من المدفوع</span>
                                                        <span v-else-if="v.price_diff > 0.0001" class="mr-2" style="color: #059669;">فارق: @{{ v.formatted_price_diff }}</span>
                                                    </div>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-sm font-semibold text-gray-700 dark:text-gray-200">
                                سبب التغيير <span style="color: #dc2626;">*</span>
                            </label>
                            <textarea
                                v-model="replaceModal.reason"
                                rows="2"
                                class="w-full rounded-md border px-3 py-2 text-sm text-gray-600 transition-all hover:border-gray-400 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                                placeholder="مثال: اللون المطلوب غير متوفر وتم الاتفاق مع العميل على البديل..."
                            ></textarea>
                        </div>

                        <p v-if="replaceModal.error" class="text-xs font-medium" style="color: #dc2626;">
                            @{{ replaceModal.error }}
                        </p>
                    </div>
                </x-slot>

                <x-slot:footer>
                    <div class="flex w-full items-center justify-between gap-2.5">
                        <div class="text-xs text-gray-600 dark:text-gray-300">
                            <span v-if="replaceModal.selectedOption && replaceModal.selectedOption.price_diff > 0.0001 && replaceModal.refundsToWallet">
                                سيتم إرجاع <strong style="color: #059669;">@{{ replaceModal.selectedOption.formatted_price_diff }}</strong> لمحفظة العميل.
                            </span>
                        </div>
                        <div class="flex gap-2.5">
                            <button
                                type="button"
                                class="secondary-button"
                                :disabled="replaceModal.submitting"
                                @click="closeReplaceModal"
                            >
                                إلغاء
                            </button>
                            <button
                                type="button"
                                class="primary-button"
                                :disabled="replaceModal.submitting || !replaceModal.selectedProductId"
                                @click="submitReplace"
                            >
                                @{{ replaceModal.submitting ? 'جاري الاستبدال...' : 'تأكيد تغيير المنتج' }}
                            </button>
                        </div>
                    </div>
                </x-slot>
            </x-admin::modal>
        </div>
    </script>

    <script type="module">
        app.component('v-order-item-modification', {
            template: '#v-order-item-modification-template',

            data() {
                return {
                    cancelModal: {
                        orderId: null,
                        itemId: null,
                        itemName: '',
                        formattedTotal: '',
                        refundsToWallet: false,
                        reason: '',
                        submitting: false,
                        error: '',
                    },
                    replaceModal: {
                        orderId: null,
                        itemId: null,
                        itemName: '',
                        formattedMaxPaid: '',
                        refundsToWallet: false,
                        tab: 'variants',
                        search: '',
                        loading: false,
                        sameProductVariants: [],
                        sameCategoryProducts: [],
                        selectedProductId: null,
                        selectedOption: null,
                        reason: '',
                        submitting: false,
                        error: '',
                    },
                    searchTimer: null,
                };
            },

            mounted() {
                window.addEventListener('open-cancel-item-modal', this.handleOpenCancel);
                window.addEventListener('open-replace-item-modal', this.handleOpenReplace);
            },

            beforeUnmount() {
                window.removeEventListener('open-cancel-item-modal', this.handleOpenCancel);
                window.removeEventListener('open-replace-item-modal', this.handleOpenReplace);
            },

            methods: {
                handleOpenCancel(event) {
                    const detail = event.detail || {};
                    this.cancelModal = {
                        orderId: detail.orderId,
                        itemId: detail.itemId,
                        itemName: detail.itemName || '',
                        formattedTotal: detail.formattedTotal || '',
                        refundsToWallet: Boolean(detail.refundsToWallet),
                        reason: '',
                        submitting: false,
                        error: '',
                    };
                    this.$refs.cancelItemModal?.open();
                },

                closeCancelModal() {
                    this.$refs.cancelItemModal?.close();
                },

                submitCancel() {
                    if (!this.cancelModal.reason.trim()) {
                        this.cancelModal.error = 'يرجى إدخال سبب الإلغاء.';
                        return;
                    }

                    this.cancelModal.submitting = true;
                    this.cancelModal.error = '';

                    const url = `{{ url(config('app.admin_url', 'admin').'/sales/orders') }}/${this.cancelModal.orderId}/items/${this.cancelModal.itemId}/cancel`;

                    this.$axios.post(url, { reason: this.cancelModal.reason })
                        .then(response => {
                            this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                            this.closeCancelModal();
                            window.location.reload();
                        })
                        .catch(error => {
                            this.cancelModal.error = error.response?.data?.message || 'حدث خطأ أثناء إلغاء المنتج.';
                        })
                        .finally(() => {
                            this.cancelModal.submitting = false;
                        });
                },

                handleOpenReplace(event) {
                    const detail = event.detail || {};
                    this.replaceModal = {
                        orderId: detail.orderId,
                        itemId: detail.itemId,
                        itemName: detail.itemName || '',
                        formattedMaxPaid: detail.formattedTotal || '',
                        refundsToWallet: Boolean(detail.refundsToWallet),
                        tab: 'variants',
                        search: '',
                        loading: true,
                        sameProductVariants: [],
                        sameCategoryProducts: [],
                        selectedProductId: null,
                        selectedOption: null,
                        reason: '',
                        submitting: false,
                        error: '',
                    };

                    this.$refs.replaceItemModal?.open();
                    this.loadOptions();
                },

                closeReplaceModal() {
                    this.$refs.replaceItemModal?.close();
                },

                debouncedLoadOptions() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => this.loadOptions(), 300);
                },

                loadOptions() {
                    this.replaceModal.loading = true;
                    this.replaceModal.error = '';

                    const url = `{{ url(config('app.admin_url', 'admin').'/sales/orders') }}/${this.replaceModal.orderId}/items/${this.replaceModal.itemId}/replacement-options`;

                    this.$axios.get(url, { params: { search: this.replaceModal.search } })
                        .then(response => {
                            const data = response.data.data || {};
                            this.replaceModal.sameProductVariants = data.same_product_variants || [];
                            this.replaceModal.sameCategoryProducts = data.same_category_products || [];
                            if (!this.replaceModal.sameProductVariants.length && this.replaceModal.sameCategoryProducts.length && !this.replaceModal.search) {
                                this.replaceModal.tab = 'category';
                            }
                        })
                        .catch(error => {
                            this.replaceModal.error = error.response?.data?.message || 'تعذر جلب الخيارات البديلة.';
                        })
                        .finally(() => {
                            this.replaceModal.loading = false;
                        });
                },

                selectOption(option) {
                    this.replaceModal.selectedOption = option;
                },

                submitReplace() {
                    if (!this.replaceModal.selectedProductId) {
                        this.replaceModal.error = 'يرجى اختيار المنتج البديل.';
                        return;
                    }
                    if (!this.replaceModal.reason.trim()) {
                        this.replaceModal.error = 'يرجى إدخال سبب تغيير المنتج.';
                        return;
                    }

                    this.replaceModal.submitting = true;
                    this.replaceModal.error = '';

                    const url = `{{ url(config('app.admin_url', 'admin').'/sales/orders') }}/${this.replaceModal.orderId}/items/${this.replaceModal.itemId}/replace`;

                    this.$axios.post(url, {
                        new_product_id: this.replaceModal.selectedProductId,
                        reason: this.replaceModal.reason,
                    })
                        .then(response => {
                            this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                            this.closeReplaceModal();
                            window.location.reload();
                        })
                        .catch(error => {
                            this.replaceModal.error = error.response?.data?.message || 'حدث خطأ أثناء استبدال المنتج.';
                        })
                        .finally(() => {
                            this.replaceModal.submitting = false;
                        });
                },
            },
        });
    </script>
@endPushOnce
