{!! view_render_event('bagisto.admin.sales.order.create.cart.payment.before') !!}

@php
    $offlineDestinations = [];
    if (class_exists(\Webkul\OfflinePayments\Models\OfflinePaymentDestination::class)) {
        $offlineDestinations = \Webkul\OfflinePayments\Models\OfflinePaymentDestination::query()
            ->with(['account', 'currency'])
            ->where('is_active', true)
            ->whereHas('account', fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')
            ->get()
            ->map(function ($dest) {
                return [
                    'id' => $dest->id,
                    'display_name' => $dest->account?->display_name ?? '',
                    'provider_name' => $dest->account?->provider_name ?? '',
                    'recipient_name' => $dest->account?->recipient_name ?? '',
                    'account_identifier' => $dest->account_identifier ?? '',
                    'swift_code' => $dest->swift_code ?? '',
                    'currency_code' => $dest->currency?->code ?? '',
                    'logo_url' => $dest->account?->logo_path ? \Illuminate\Support\Facades\Storage::url($dest->account->logo_path) : null,
                ];
            })
            ->values()
            ->all();
    }
@endphp

<v-cart-payment-methods
    :methods="paymentMethods"
    @processing="stepForward"
    @processed="stepProcessed"
>
    <!-- Payment Method shimmer Effect -->
    <x-admin::shimmer.sales.orders.create.cart.payment />
</v-cart-payment-methods>

{!! view_render_event('bagisto.admin.sales.order.create.cart.payment.after') !!}

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-cart-payment-methods-template"
    >
        <div
            class="box-shadow rounded bg-white dark:bg-gray-900"
            id="payment-step-container"
        >
            <div class="flex items-center border-b p-4 dark:border-gray-800">
                <p class="text-base font-semibold text-gray-800 dark:text-white">
                    @lang('admin::app.sales.orders.create.cart.payment.title')
                </p>
            </div>

            <!-- Payment Cards -->
            <template v-if="! methods">
                <!-- Payment Method Shimmer Effect -->
                <x-admin::shimmer.sales.orders.create.cart.payment />
            </template>

            <template v-else>
                <div class="grid">
                    {!! view_render_event('bagisto.admin.sales.order.create.cart.payment.before') !!}

                    <div
                        v-for="payment in methods"
                        :key="payment.method"
                        class="border-b dark:border-gray-800"
                    >
                        <label
                            class="flex cursor-pointer items-center gap-2 p-4 transition-all hover:bg-gray-50 dark:hover:bg-gray-950"
                            :for="payment.method"
                        >
                            <x-admin::form.control-group.control
                                type="radio"
                                name="payment_method"
                                ::id="payment.method"
                                ::for="payment.method"
                                ::value="payment.method"
                                @change="onMethodSelected(payment)"
                            />

                            <p class="text-base font-medium text-gray-600 dark:text-gray-300">
                                @{{ payment.method_title }}
                            </p>
                        </label>

                        <!-- Offline Payment Accounts / Destinations Selection -->
                        <div
                            v-if="(payment.method === 'offline_payments' || payment.method === 'moneytransfer') && selectedMethod === payment.method && offlineDestinations.length"
                            class="space-y-2 border-t border-gray-100 bg-gray-50 px-4 py-3 dark:border-gray-800 dark:bg-gray-950"
                        >
                            <p class="text-xs font-semibold text-gray-600 dark:text-gray-300">
                                اختر حساب / محفظة التحويل المالي:
                            </p>

                            <label
                                v-for="dest in offlineDestinations"
                                :key="dest.id"
                                class="flex cursor-pointer items-start gap-2.5 rounded-lg border bg-white p-3 transition-all dark:border-gray-700 dark:bg-gray-900"
                                :style="selectedOfflineDestinationId === dest.id ? 'border-color: #2563eb; background-color: rgba(37, 99, 235, 0.05);' : ''"
                                @click="selectOfflineDestination(payment, dest)"
                            >
                                <input
                                    type="radio"
                                    name="selected_offline_destination_id"
                                    :value="dest.id"
                                    :checked="selectedOfflineDestinationId === dest.id"
                                    class="mt-1"
                                />

                                <img
                                    v-if="dest.logo_url"
                                    :src="dest.logo_url"
                                    class="h-8 w-8 rounded border object-cover"
                                    :alt="dest.display_name"
                                />

                                <div class="grid gap-0.5 text-xs text-gray-600 dark:text-gray-300">
                                    <p class="text-sm font-semibold text-gray-800 dark:text-white">
                                        @{{ dest.display_name }}
                                        <span v-if="dest.currency_code" class="text-xs font-normal text-gray-500">(@{{ dest.currency_code }})</span>
                                    </p>
                                    <p v-if="dest.recipient_name">المستلم: @{{ dest.recipient_name }}</p>
                                    <p v-if="dest.account_identifier">رقم الحساب: <span class="font-semibold">@{{ dest.account_identifier }}</span></p>
                                    <p v-if="dest.swift_code">ملاحظة / رمز: @{{ dest.swift_code }}</p>
                                </div>
                            </label>
                        </div>
                    </div>

                    {!! view_render_event('bagisto.admin.sales.order.create.cart.payment.after') !!}
                </div>
            </template>
        </div>
    </script>

    <script type="module">
        app.component('v-cart-payment-methods', {
            template: '#v-cart-payment-methods-template',

            props: {
                methods: {
                    type: Object,
                    required: true,
                    default: () => null,
                },
            },

            emits: ['processing', 'processed'],

            data() {
                return {
                    selectedMethod: null,
                    offlineDestinations: @json($offlineDestinations),
                    selectedOfflineDestinationId: null,
                };
            },

            methods: {
                onMethodSelected(payment) {
                    this.selectedMethod = payment.method;

                    if ((payment.method === 'offline_payments' || payment.method === 'moneytransfer') && this.offlineDestinations.length) {
                        if (! this.selectedOfflineDestinationId) {
                            this.selectedOfflineDestinationId = this.offlineDestinations[0].id;
                        }
                        this.store({
                            ...payment,
                            selected_offline_destination_id: this.selectedOfflineDestinationId,
                            selected_offline_account_id: this.selectedOfflineDestinationId,
                        });
                        return;
                    }

                    this.store(payment);
                },

                selectOfflineDestination(payment, dest) {
                    this.selectedOfflineDestinationId = dest.id;
                    this.store({
                        ...payment,
                        selected_offline_destination_id: dest.id,
                        selected_offline_account_id: dest.id,
                    });
                },

                store(selectedMethod) {
                    this.$emit('processing', 'review');

                    this.$axios.post("{{ route('admin.sales.cart.payment_methods.store', $cart->id) }}", {
                            payment: selectedMethod
                        })
                        .then(response => {
                            this.$emit('processed', response.data.cart);
                        })
                        .catch(error => {
                            this.$emit('processing', 'payment');

                            if (error.response?.data?.redirect_url) {
                                window.location.href = error.response.data.redirect_url;
                            }
                        });
                },
            },
        });
    </script>
@endPushOnce
