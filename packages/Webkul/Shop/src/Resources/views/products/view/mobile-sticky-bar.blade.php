<v-mobile-sticky-bar
    :product-id="{{ $product->id }}"
    :is-saleable="{{ ($pdpViewData['is_saleable'] ?? $product->isSaleable(1)) ? 'true' : 'false' }}"
    :price-html='@json($product->getTypeInstance()->getPriceHtml())'
    :product-type="'{{ $product->type }}'"
>
</v-mobile-sticky-bar>

@pushonce('scripts')
    <script
        type="text/x-template"
        id="v-mobile-sticky-bar-template"
    >
        <div
            v-if="isMounted"
            class="fixed bottom-0 left-0 right-0 z-50 flex items-center justify-between gap-2.5 border-t border-zinc-200 bg-white px-3 py-2.5 shadow-2xl transition-all duration-300 ease-in-out md:hidden max-w-full overflow-hidden"
            :class="isVisible ? 'translate-y-0 opacity-100 pointer-events-auto' : 'translate-y-full opacity-0 pointer-events-none'"
        >
            <!-- Price Display -->
            <div class="flex flex-col shrink-0 min-w-0">
                <span class="text-[10px] leading-tight text-zinc-500 font-medium">
                    {{ app()->getLocale() === 'ar' ? 'السعر' : 'Price' }}
                </span>
                <div 
                    class="flex items-baseline gap-1.5 text-base font-bold text-navyBlue [&_.regular-price]:hidden [&_.final-price]:text-base [&_.final-price]:font-bold [&_.final-price]:text-navyBlue whitespace-nowrap"
                    v-html="livePriceHtml"
                >
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center gap-1.5 sm:gap-2 flex-1 min-w-0 max-w-[260px]">
                <template v-if="! isSaleable">
                    <button
                        type="button"
                        class="w-full rounded-xl bg-zinc-200 px-3 py-2.5 text-xs font-semibold text-zinc-500 cursor-not-allowed truncate"
                        disabled
                    >
                        @lang('shop::app.products.view.out-of-stock')
                    </button>
                </template>

                <template v-else-if="requiresSelection">
                    <button
                        type="button"
                        class="w-full rounded-xl bg-navyBlue px-3 py-2.5 text-xs font-semibold text-white shadow-md active:scale-95 transition-all truncate"
                        @click="scrollToOptions"
                    >
                        {{ app()->getLocale() === 'ar' ? 'اختر المواصفات' : 'Select Options' }}
                    </button>
                </template>

                <template v-else>
                    <button
                        type="button"
                        class="flex-1 min-w-0 rounded-xl border border-navyBlue bg-white px-2 py-2.5 text-[11px] sm:text-xs font-semibold text-navyBlue hover:bg-zinc-50 active:scale-95 transition-all whitespace-nowrap truncate"
                        @click="triggerAddToCart(0)"
                    >
                        @lang('shop::app.products.view.add-to-cart')
                    </button>

                    <button
                        type="button"
                        class="flex-1 min-w-0 rounded-xl bg-navyBlue px-2 py-2.5 text-[11px] sm:text-xs font-semibold text-white shadow-md hover:bg-opacity-90 active:scale-95 transition-all whitespace-nowrap truncate"
                        @click="triggerAddToCart(1)"
                    >
                        @lang('shop::app.products.view.buy-now')
                    </button>
                </template>
            </div>
        </div>
    </script>

    <script type="module">
        app.component('v-mobile-sticky-bar', {
            template: '#v-mobile-sticky-bar-template',

            props: {
                productId: Number,
                isSaleable: Boolean,
                priceHtml: String,
                productType: String,
            },

            data() {
                return {
                    isMounted: false,
                    isVisible: false,
                    requiresSelection: false,
                    livePriceHtml: this.priceHtml,
                    observer: null,
                };
            },

            mounted() {
                this.isMounted = true;
                this.requiresSelection = (this.productType === 'configurable');

                this.$nextTick(() => {
                    this.initObserver();
                });

                this.$emitter.on('configurable-variant-selected-event', (variantId) => {
                    if (variantId && variantId > 0) {
                        this.requiresSelection = false;
                    } else if (this.productType === 'configurable') {
                        this.requiresSelection = true;
                    }

                    this.$nextTick(() => {
                        const mainFinalPrice = document.querySelector('#primary-pdp-cta-container')?.closest('form')?.querySelector('.final-price');
                        if (mainFinalPrice) {
                            this.livePriceHtml = `<p class="final-price">${mainFinalPrice.innerHTML}</p>`;
                        }
                    });
                });
            },

            methods: {
                initObserver() {
                    const sentinel = document.querySelector('#primary-pdp-cta-container');

                    if (! sentinel) {
                        return;
                    }

                    this.observer = new IntersectionObserver((entries) => {
                        entries.forEach(entry => {
                            // Sticky bar becomes visible when main CTA container is scrolled out of viewport
                            this.isVisible = ! entry.isIntersecting;
                        });
                    }, { threshold: 0.1 });

                    this.observer.observe(sentinel);
                },

                scrollToOptions() {
                    const optionsContainer = document.querySelector('#selected_configurable_option')?.parentElement || document.querySelector('#primary-pdp-cta-container');
                    if (optionsContainer) {
                        optionsContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                },

                triggerAddToCart(isBuyNow) {
                    const ctaContainer = document.querySelector('#primary-pdp-cta-container');

                    if (! ctaContainer) {
                        return;
                    }

                    const targetBtn = isBuyNow
                        ? (ctaContainer.querySelector('button.primary-button') || ctaContainer.querySelectorAll('button[type="submit"]')[1])
                        : (ctaContainer.querySelector('button.secondary-button') || ctaContainer.querySelectorAll('button[type="submit"]')[0]);

                    if (targetBtn) {
                        targetBtn.click();
                    }
                },
            },

            unmounted() {
                if (this.observer) {
                    this.observer.disconnect();
                }
            },
        });
    </script>
@endpushonce
