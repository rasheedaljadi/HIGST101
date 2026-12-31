@inject ('reviewHelper', 'Webkul\Product\Helpers\Review')
@inject ('productViewHelper', 'Webkul\Product\Helpers\View')

@php
    $avgRatings = $reviewHelper->getAverageRating($product);

    $percentageRatings = $reviewHelper->getPercentageRating($product);

    $customAttributeValues = $productViewHelper->getAdditionalData($product);

    $attributeData = collect($customAttributeValues)->filter(fn ($item) => ! empty($item['value']));
@endphp

<!-- SEO Meta Content -->
@push('meta')
    <?php $productBaseImage = product_image()->getProductBaseImage($product); ?>

    <!-- LCP Image Preload Candidate -->
    <link rel="preload" as="image" href="{{ $productBaseImage['large_image_url'] }}" fetchpriority="high" type="image/webp"/>

    <meta name="description" content="{{ trim($product->meta_description) != "" ? $product->meta_description : \Illuminate\Support\Str::limit(strip_tags($product->description), 120, '') }}"/>

    <meta name="keywords" content="{{ $product->meta_keywords }}"/>

    <!-- SEO JSON-LD Structured Data Schemas -->
    <script type="application/ld+json">
        {
            "@@context": "https://schema.org/",
            "@type": "Product",
            "name": "{{ addslashes($product->name) }}",
            "image": [
                "{{ $productBaseImage['large_image_url'] }}"
            ],
            "description": "{{ addslashes(trim(strip_tags($product->description))) }}",
            "sku": "{{ $product->sku }}",
            "brand": {
                "@type": "Brand",
                "name": "HIGEST"
            },
            "offers": {
                "@type": "Offer",
                "url": "{{ route('shop.product_or_category.index', $product->url_key) }}",
                "priceCurrency": "{{ core()->getCurrentCurrencyCode() }}",
                "price": "{{ $product->getTypeInstance()->getMinimalPrice() }}",
                "itemCondition": "https://schema.org/NewCondition",
                "availability": "{{ $product->isSaleable(1) ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock' }}"
            },
            "breadcrumb": {
                "@type": "BreadcrumbList",
                "itemListElement": [
                    {
                        "@type": "ListItem",
                        "position": 1,
                        "name": "Home",
                        "item": "{{ route('shop.home.index') }}"
                    },
                    {
                        "@type": "ListItem",
                        "position": 2,
                        "name": "{{ addslashes($product->name) }}",
                        "item": "{{ route('shop.product_or_category.index', $product->url_key) }}"
                    }
                ]
            }
        }
    </script>

    <meta name="twitter:card" content="summary_large_image" />

    <meta name="twitter:title" content="{{ $product->name }}" />

    <meta name="twitter:description" content="{!! htmlspecialchars(trim(strip_tags($product->description))) !!}" />

    <meta name="twitter:image:alt" content="" />

    <meta name="twitter:image" content="{{ $productBaseImage['medium_image_url'] }}" />

    <meta property="og:type" content="og:product" />

    <meta property="og:title" content="{{ $product->name }}" />

    <meta property="og:image" content="{{ $productBaseImage['medium_image_url'] }}" />

    <meta property="og:description" content="{!! htmlspecialchars(trim(strip_tags($product->description))) !!}" />

    <meta property="og:url" content="{{ route('shop.product_or_category.index', $product->url_key) }}" />
@endpush

<!-- Page Layout -->
<x-shop::layouts>
    <!-- Page Title -->
    <x-slot:title>
        {{ trim($product->meta_title) != "" ? $product->meta_title : $product->name }}
    </x-slot>

    {!! view_render_event('bagisto.shop.products.view.before', ['product' => $product]) !!}


    <!-- Product Information Vue Component -->
    <v-product>
        <x-shop::shimmer.products.view />
    </v-product>

    <!-- Information Section (Tabs for Tablets, Laptops & Desktops: md and up) -->
    <div class="mt-14 max-md:hidden">
        <div>
            <x-shop::tabs
                position="center"
                ref="productTabs"
            >
                <!-- Description Tab -->
                {!! view_render_event('bagisto.shop.products.view.description.before', ['product' => $product]) !!}

                <x-shop::tabs.item
                    id="descritpion-tab"
                    class="container mt-[60px] !p-0"
                    :title="trans('shop::app.products.view.description')"
                    :is-selected="false"
                >
                    <div class="container mt-[60px] max-1180:px-5">
                        @if (core()->getCurrentLocale()->direction === 'rtl')
                            <style>
                                .pdp-desc-rtl,
                                .pdp-desc-rtl p,
                                .pdp-desc-rtl div,
                                .pdp-desc-rtl ul,
                                .pdp-desc-rtl ol,
                                .pdp-desc-rtl li,
                                .pdp-desc-rtl h1,
                                .pdp-desc-rtl h2,
                                .pdp-desc-rtl h3,
                                .pdp-desc-rtl h4 {
                                    direction: rtl !important;
                                    text-align: right !important;
                                }
                            </style>
                        @endif
                        <div
                            class="text-lg text-zinc-500 max-1180:text-sm {{ core()->getCurrentLocale()->direction === 'rtl' ? 'pdp-desc-rtl' : '' }}"
                            dir="{{ core()->getCurrentLocale()->direction }}"
                            v-pre
                        >
                            {!! clean_product_description($product->description) !!}
                        </div>
                    </div>
                </x-shop::tabs.item>

                {!! view_render_event('bagisto.shop.products.view.description.after', ['product' => $product]) !!}

                <!-- Additional Information Tab -->
                @if(count($attributeData))
                    <x-shop::tabs.item
                        id="information-tab"
                        class="container mt-[60px] !p-0"
                        :title="trans('shop::app.products.view.additional-information')"
                        :is-selected="false"
                    >
                        <div class="container mt-[60px] max-1180:px-5">
                            <div class="mt-8 grid max-w-max grid-cols-[auto_1fr] gap-4">
                                @foreach ($customAttributeValues as $customAttributeValue)
                                    @if (! empty($customAttributeValue['value']))
                                        <div class="grid">
                                            <p class="text-base text-black">
                                                {!! $customAttributeValue['label'] !!}
                                            </p>
                                        </div>

                                        @if ($customAttributeValue['type'] == 'file')
                                            <a
                                                href="{{ Storage::url($product[$customAttributeValue['code']]) }}"
                                                download="{{ $customAttributeValue['label'] }}"
                                            >
                                                <span class="icon-download text-2xl"></span>
                                            </a>
                                        @elseif ($customAttributeValue['type'] == 'image')
                                            <a
                                                href="{{ Storage::url($product[$customAttributeValue['code']]) }}"
                                                download="{{ $customAttributeValue['label'] }}"
                                            >
                                                <img
                                                    class="min-h-5 min-w-5 h-5 w-5"
                                                    src="{{ Storage::url($customAttributeValue['value']) }}"
                                                />
                                            </a>
                                        @else
                                            <div class="grid">
                                                <p class="text-base text-zinc-500">
                                                    {!! $customAttributeValue['value'] !!}
                                                </p>
                                            </div>
                                        @endif
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    </x-shop::tabs.item>
                @endif

                <!-- Reviews Tab -->
                <x-shop::tabs.item
                    id="review-tab"
                    class="container mt-[60px] !p-0"
                    :title="trans('shop::app.products.view.review')"
                    :is-selected="false"
                >
                    @include('shop::products.view.reviews')
                </x-shop::tabs.item>

                <!-- Related Products Tab (Default Active) -->
                <x-shop::tabs.item
                    id="related-products-tab"
                    class="container !p-0"
                    :title="trans('shop::app.products.view.related-product-title')"
                    :is-selected="true"
                >
                    <div class="max-1180:px-5 [&_.container]:!mt-8 [&_.container]:!p-0">
                        <x-shop::products.carousel
                            :title="trans('shop::app.products.view.related-product-title')"
                            :src="route('shop.api.products.related.index', ['id' => $product->id])"
                        />

                        <x-shop::products.carousel
                            :title="trans('shop::app.products.view.up-sell-title')"
                            :src="route('shop.api.products.up-sell.index', ['id' => $product->id])"
                        />
                    </div>
                </x-shop::tabs.item>
            </x-shop::tabs>
        </div>
    </div>

    <!-- Information Section (Collapsible Accordions for Mobile Phones: < md) -->
    <div class="container mt-6 grid grid-cols-1 gap-3 !p-0 max-md:!px-4 md:hidden overflow-x-hidden [&>*]:min-w-0">
        <!-- Description Accordion -->
        <x-shop::accordion
            class="max-md:border-none"
            :is-active="false"
        >
            <x-slot:header class="bg-gray-100 max-md:!py-3 max-sm:!py-2">
                <p class="text-base font-medium">
                    @lang('shop::app.products.view.description')
                </p>
            </x-slot>

            <x-slot:content class="max-sm:px-0">
                <div
                    class="mb-5 text-lg text-zinc-500 max-1180:text-sm max-md:mb-1 max-md:px-4 overflow-x-auto max-w-full break-words [&_table]:w-full [&_table]:max-w-full [&_img]:max-w-full [&_img]:h-auto {{ core()->getCurrentLocale()->direction === 'rtl' ? 'pdp-desc-rtl' : '' }}"
                    dir="{{ core()->getCurrentLocale()->direction }}"
                >
                    {!! clean_product_description($product->description) !!}
                </div>
            </x-slot>
        </x-shop::accordion>

        <!-- Additional Information Accordion -->
        @if (count($attributeData))
            <x-shop::accordion
                class="max-md:border-none"
                :is-active="false"
            >
                <x-slot:header class="bg-gray-100 max-md:!py-3 max-sm:!py-2">
                    <p class="text-base font-medium">
                        @lang('shop::app.products.view.additional-information')
                    </p>
                </x-slot>

                <x-slot:content class="max-sm:px-0">
                    <div class="container max-1180:px-5">
                        <div class="grid max-w-full grid-cols-[auto_minmax(0,1fr)] gap-4 text-lg text-zinc-500 max-1180:text-sm">
                            @foreach ($customAttributeValues as $customAttributeValue)
                                @if (! empty($customAttributeValue['value']))
                                    <div class="grid">
                                        <p
                                            class="text-base text-black"
                                            v-pre
                                        >
                                            {{ $customAttributeValue['label'] }}
                                        </p>
                                    </div>

                                    @if ($customAttributeValue['type'] == 'file')
                                        <a
                                            href="{{ Storage::url($product[$customAttributeValue['code']]) }}"
                                            download="{{ $customAttributeValue['label'] }}"
                                        >
                                            <span class="icon-download text-2xl"></span>
                                        </a>
                                    @elseif ($customAttributeValue['type'] == 'image')
                                        <a
                                            href="{{ Storage::url($product[$customAttributeValue['code']]) }}"
                                            download="{{ $customAttributeValue['label'] }}"
                                        >
                                            <img
                                                class="min-h-5 min-w-5 h-5 w-5"
                                                src="{{ Storage::url($customAttributeValue['value']) }}"
                                                alt="Product Image"
                                            />
                                        </a>
                                    @else
                                        <div class="grid">
                                            <p
                                                class="text-base text-zinc-500"
                                                v-pre
                                            >
                                                {{ $customAttributeValue['value'] ?? '-' }}
                                            </p>
                                        </div>
                                    @endif
                                @endif
                            @endforeach
                        </div>
                    </div>
                </x-slot>
            </x-shop::accordion>
        @endif

        <!-- Reviews Accordion -->
        <x-shop::accordion
            class="max-md:border-none"
            :is-active="false"
        >
            <x-slot:header
                class="bg-gray-100 max-md:!py-3 max-sm:!py-2"
                id="review-accordian-button"
            >
                <p class="text-base font-medium">
                    @lang('shop::app.products.view.review')
                </p>
            </x-slot>

            <x-slot:content>
                @include('shop::products.view.reviews')
            </x-slot>
        </x-shop::accordion>

        <!-- Related Products Accordion (Default Active on Mobile) -->
        <x-shop::accordion
            class="max-md:border-none"
            :is-active="true"
        >
            <x-slot:header class="bg-gray-100 max-md:!py-3 max-sm:!py-2">
                <p class="text-base font-medium">
                    @lang('shop::app.products.view.related-product-title')
                </p>
            </x-slot>

            <x-slot:content class="max-sm:px-0">
                <div class="min-w-0 max-w-full overflow-hidden max-md:px-2 [&_.container]:!mt-2 [&_.container]:!p-0">
                    <x-shop::products.carousel
                        :title="trans('shop::app.products.view.related-product-title')"
                        :src="route('shop.api.products.related.index', ['id' => $product->id])"
                    />

                    <x-shop::products.carousel
                        :title="trans('shop::app.products.view.up-sell-title')"
                        :src="route('shop.api.products.up-sell.index', ['id' => $product->id])"
                    />
                </div>
            </x-slot>
        </x-shop::accordion>
    </div>

    @include('shop::products.view.mobile-sticky-bar')

    {!! view_render_event('bagisto.shop.products.view.after', ['product' => $product]) !!}

@pushonce('scripts')
    <script
        type="text/x-template"
        id="v-product-template"
        >
            <x-shop::form
                v-slot="{ meta, errors, handleSubmit }"
                as="div"
            >
                <form
                    ref="formData"
                    @submit="handleSubmit($event, addToCart)"
                >
                    <input
                        type="hidden"
                        name="product_id"
                        value="{{ $product->id }}"
                    >

                    <input
                        type="hidden"
                        name="is_buy_now"
                        v-model="is_buy_now"
                    >

                    <div class="container px-[60px] max-1180:px-0 max-md:overflow-x-hidden">
                        <div class="mt-12 flex gap-9 max-md:flex-wrap max-lg:mt-0 max-sm:gap-y-4">
                            <!-- Gallery Blade Inclusion -->
                            @include('shop::products.view.gallery')

                            <!-- Details -->
                            <div class="relative min-w-0 max-w-[590px] max-md:w-full max-md:max-w-full max-md:px-5 max-sm:px-4">
                                {!! view_render_event('bagisto.shop.products.name.before', ['product' => $product]) !!}

                                <div class="flex justify-between gap-4 items-start">
                                    <h1 class="break-words text-3xl font-medium max-sm:text-xl flex-1" v-pre>
                                        {{ $product->name }}
                                    </h1>

                                    <div class="flex flex-col items-center gap-2.5 shrink-0">
                                        <!-- Wishlist Icon -->
                                        @if (core()->getConfigData('customer.settings.wishlist.wishlist_option'))
                                            <div
                                                class="max-sm:min-h-7 max-sm:min-w-7 flex max-h-[46px] min-h-[46px] min-w-[46px] cursor-pointer items-center justify-center rounded-full border bg-white text-2xl transition-all hover:opacity-[0.8] max-sm:max-h-7 max-sm:text-base shadow-sm"
                                                role="button"
                                                aria-label="@lang('shop::app.products.view.add-to-wishlist')"
                                                title="@lang('shop::app.products.view.add-to-wishlist')"
                                                tabindex="0"
                                                :class="isWishlist ? 'icon-heart-fill text-red-600' : 'icon-heart'"
                                                @click="addToWishlist"
                                            >
                                            </div>
                                        @endif

                                        <!-- Compare Icon (directly below Wishlist icon) -->
                                        @if (core()->getConfigData('catalog.products.settings.compare_option'))
                                            {!! view_render_event('bagisto.shop.products.view.compare.before', ['product' => $product]) !!}

                                            <div
                                                class="max-sm:min-h-7 max-sm:min-w-7 flex max-h-[46px] min-h-[46px] min-w-[46px] cursor-pointer items-center justify-center rounded-full border bg-white text-xl transition-all hover:opacity-[0.8] max-sm:max-h-7 max-sm:text-base shadow-sm"
                                                role="button"
                                                aria-label="@lang('shop::app.products.view.compare')"
                                                title="@lang('shop::app.products.view.compare')"
                                                tabindex="0"
                                                @click="is_buy_now=0; addToCompare({{ $product->id }})"
                                            >
                                                <span class="icon-compare text-xl"></span>
                                            </div>

                                            {!! view_render_event('bagisto.shop.products.view.compare.after', ['product' => $product]) !!}
                                        @endif

                                        <!-- Share Icon (inline with wishlist & compare) -->
                                        @if (core()->getConfigData('catalog.products.social_share.enabled'))
                                            <div
                                                id="higst-share-btn-inline"
                                                class="max-sm:min-h-7 max-sm:min-w-7 flex max-h-[46px] min-h-[46px] min-w-[46px] cursor-pointer items-center justify-center rounded-full border bg-white text-xl transition-all hover:opacity-[0.8] max-sm:max-h-7 max-sm:text-base shadow-sm"
                                                role="button"
                                                aria-label="@lang('admin::app.configuration.index.catalog.products.social-share.share')"
                                                title="@lang('admin::app.configuration.index.catalog.products.social-share.share')"
                                                tabindex="0"
                                                onclick="higstOpenShareModal()"
                                            >
                                                <span class="icon-share text-xl"></span>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                {!! view_render_event('bagisto.shop.products.name.after', ['product' => $product]) !!}

                                <!-- Rating -->
                                {!! view_render_event('bagisto.shop.products.rating.before', ['product' => $product]) !!}

                                @if ($totalRatings = $reviewHelper->getTotalFeedback($product))
                                    <!-- Scroll To Reviews Section and Activate Reviews Tab -->
                                    <div
                                        class="mt-1 w-max cursor-pointer max-sm:mt-1.5"
                                        role="button"
                                        tabindex="0"
                                        @click="scrollToReview"
                                    >
                                        <x-shop::products.ratings
                                            class="transition-all hover:border-gray-400 max-sm:px-3 max-sm:py-1"
                                            :average="$avgRatings"
                                            :total="$totalRatings"
                                            ::rating="true"
                                        />
                                    </div>
                                @endif

                                {!! view_render_event('bagisto.shop.products.rating.after', ['product' => $product]) !!}

                                <!-- Stock Meter Indicator & Choice Badge -->
                                <x-shop::products.stock-meter
                                    :total-qty="$pdpViewData['total_qty'] ?? 0"
                                    :in-stock="$pdpViewData['in_stock'] ?? true"
                                    :product="$product"
                                />

                                <!-- Pricing -->
                                {!! view_render_event('bagisto.shop.products.price.before', ['product' => $product]) !!}

                                <p class="mt-[22px] flex items-center gap-2.5 text-2xl !font-medium max-sm:mt-2 max-sm:gap-x-2.5 max-sm:gap-y-0 max-sm:text-lg">
                                    {!! $product->getTypeInstance()->getPriceHtml() !!}
                                </p>

                                @if (\Webkul\Tax\Facades\Tax::isInclusiveTaxProductPrices())
                                    <span class="text-sm font-normal text-zinc-500 max-sm:text-xs">
                                        (@lang('shop::app.products.view.tax-inclusive'))
                                    </span>
                                @endif

                                @if (count($product->getTypeInstance()->getCustomerGroupPricingOffers()))
                                    <div class="mt-2.5 grid gap-1.5">
                                        @foreach ($product->getTypeInstance()->getCustomerGroupPricingOffers() as $offer)
                                            <p class="text-zinc-500 [&>*]:text-black">
                                                {!! $offer !!}
                                            </p>
                                        @endforeach
                                    </div>
                                @endif

                                {!! view_render_event('bagisto.shop.products.price.after', ['product' => $product]) !!}

                                {{-- Shipping Estimate & Return Policy Inline Row (Clean & Non-Intrusive) --}}
                                @php
                                    $shippingEstimation = $pdpViewData['shipping_estimation'] ?? null;
                                    $returnPolicy = $pdpViewData['return_policy'] ?? null;

                                    $shippingText = $shippingEstimation['text'] ?? null;
                                    $returnText = ($returnPolicy['allowed'] ?? false) ? ($returnPolicy['text'] ?? null) : null;
                                @endphp

                                @if (! empty($shippingText) || ! empty($returnText))
                                    <div class="mt-2.5 flex flex-wrap items-center gap-3 text-xs" style="color: #4b5563;">
                                        @if (! empty($shippingText))
                                            <div class="inline-flex items-center gap-1.5" style="color: #374151;">
                                                <svg class="h-4 w-4 shrink-0" style="color: #059669;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                    <rect x="1" y="3" width="15" height="13"></rect>
                                                    <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                                                    <circle cx="5.5" cy="18.5" r="2.5"></circle>
                                                    <circle cx="18.5" cy="18.5" r="2.5"></circle>
                                                </svg>
                                                <span>{{ app()->getLocale() == 'ar' ? 'التوصيل المتوقع:' : 'Est. Delivery:' }} <strong class="font-semibold" style="color: #111827;">{{ $shippingText }}</strong></span>
                                            </div>
                                        @endif

                                        @if (! empty($returnText))
                                            @if (! empty($shippingText))
                                                <span style="color: #d1d5db;">|</span>
                                            @endif
                                            <div class="inline-flex items-center gap-1.5" style="color: #374151;">
                                                <svg class="h-4 w-4 shrink-0" style="color: #2563eb;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                    <polyline points="1 4 1 10 7 10"></polyline>
                                                    <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                                                </svg>
                                                <span>{{ app()->getLocale() == 'ar' ? 'إرجاع متاح:' : 'Returns:' }} <strong class="font-semibold" style="color: #111827;">{{ $returnText }}</strong></span>
                                            </div>
                                        @endif
                                    </div>
                                @endif

                                <!-- Smart Offer Countdown Timer -->
                                <x-shop::products.pdp-countdown :product="$product" />

                                {!! view_render_event('bagisto.shop.products.short_description.before', ['product' => $product]) !!}

                                <p
                                    class="mt-6 text-lg text-zinc-500 max-sm:mt-1.5 max-sm:text-sm"
                                    v-pre
                                >
                                    {!! clean_product_description($product->short_description) !!}
                                </p>

                                {!! view_render_event('bagisto.shop.products.short_description.after', ['product' => $product]) !!}

                                @include('shop::products.view.types.simple')

                                @include('shop::products.view.types.configurable')

                                @include('shop::products.view.types.grouped')

                                @include('shop::products.view.types.bundle')

                                @include('shop::products.view.types.downloadable')

                                @include('shop::products.view.types.booking')

                                <!-- Product Actions and Quantity Box (IntersectionObserver Sentinel) -->
                                <div id="primary-pdp-cta-container">
                                    <div class="mt-6 flex items-center gap-2.5 sm:gap-3 w-full max-w-[590px] max-sm:mt-4">
                                        {!! view_render_event('bagisto.shop.products.view.quantity.before', ['product' => $product]) !!}

                                        @if ($product->getTypeInstance()->showQuantityBox())
                                            <x-shop::quantity-changer
                                                name="quantity"
                                                value="1"
                                                :max-value="$pdpViewData['total_qty'] ?? null"
                                                class="gap-x-2.5 sm:gap-x-3 rounded-xl px-3 py-2.5 max-sm:px-2.5 max-sm:py-2 text-sm shrink-0 border border-gray-300 dark:border-gray-700"
                                            />
                                        @endif

                                        {!! view_render_event('bagisto.shop.products.view.quantity.after', ['product' => $product]) !!}

                                        @if (core()->getConfigData('sales.checkout.shopping_cart.cart_page'))
                                            <!-- Add To Cart Button -->
                                            {!! view_render_event('bagisto.shop.products.view.add_to_cart.before', ['product' => $product]) !!}

                                            <x-shop::button
                                                type="submit"
                                                class="secondary-button flex-1 py-2.5 max-sm:py-2 text-xs sm:text-sm font-bold rounded-xl whitespace-nowrap min-w-0"
                                                button-type="secondary-button"
                                                :loading="false"
                                                :title="trans('shop::app.products.view.add-to-cart')"
                                                :disabled="! $product->isSaleable(1)"
                                                ::loading="isStoring.addToCart"
                                                ::disabled="isStoring.addToCart"
                                                @click="is_buy_now=0;"
                                            />

                                            {!! view_render_event('bagisto.shop.products.view.add_to_cart.after', ['product' => $product]) !!}

                                            <!-- Buy Now Button -->
                                            @if (core()->getConfigData('catalog.products.storefront.buy_now_button_display'))
                                                {!! view_render_event('bagisto.shop.products.view.buy_now.before', ['product' => $product]) !!}

                                                <x-shop::button
                                                    type="submit"
                                                    class="primary-button flex-1 py-2.5 max-sm:py-2 text-xs sm:text-sm font-bold rounded-xl whitespace-nowrap min-w-0"
                                                    button-type="primary-button"
                                                    :title="trans('shop::app.products.view.buy-now')"
                                                    :disabled="! $product->isSaleable(1)"
                                                    ::loading="isStoring.buyNow"
                                                    ::disabled="isStoring.buyNow"
                                                    @click="is_buy_now=1;"
                                                />

                                                {!! view_render_event('bagisto.shop.products.view.buy_now.after', ['product' => $product]) !!}
                                            @endif
                                        @else
                                            <button
                                                type="button"
                                                class="secondary-button flex-1 py-2.5 max-sm:py-2 text-xs sm:text-sm font-bold rounded-xl"
                                                @click="$refs.contactUsModal.open()"
                                            >
                                                @lang('shop::app.components.layouts.footer.contact-us')
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                {!! view_render_event('bagisto.shop.products.view.additional_actions.before', ['product' => $product]) !!}

                                <!-- Share Buttons Container at Bottom -->
                                <div class="mt-8 flex items-center gap-4 max-sm:mt-4 max-sm:justify-center">
                                    {!! view_render_event('bagisto.shop.products.view.additional_actions.after', ['product' => $product]) !!}
                                </div>


                            </div>
                        </div>
                    </div>
                </form>
            </x-shop::form>

            <!-- Contact Us Modal -->
            <x-shop::modal ref="contactUsModal">
                <x-slot:header>
                <h2 class="text-lg font-semibold max-md:text-base">
                        @lang('shop::app.products.view.contact-us.title')
                    </h2>
                </x-slot>

                <x-slot:content>
                    <x-shop::form :action="route('shop.home.contact_us.send_mail')">
                        <x-shop::form.control-group>
                            <x-shop::form.control-group.label class="required">
                                @lang('shop::app.products.view.contact-us.name')
                            </x-shop::form.control-group.label>

                            <x-shop::form.control-group.control
                                type="text"
                                name="name"
                                rules="required"
                                :value="old('name')"
                                :label="trans('shop::app.products.view.contact-us.name')"
                                :placeholder="trans('shop::app.products.view.contact-us.name')"
                                :aria-label="trans('shop::app.products.view.contact-us.name')"
                                aria-required="true"
                            />

                            <x-shop::form.control-group.error control-name="name" />
                        </x-shop::form.control-group>

                        <x-shop::form.control-group>
                            <x-shop::form.control-group.label class="required">
                                @lang('shop::app.products.view.contact-us.email')
                            </x-shop::form.control-group.label>

                            <x-shop::form.control-group.control
                                type="email"
                                name="email"
                                rules="required|email"
                                :value="old('email')"
                                :label="trans('shop::app.products.view.contact-us.email')"
                                :placeholder="trans('shop::app.products.view.contact-us.email')"
                                :aria-label="trans('shop::app.products.view.contact-us.email')"
                                aria-required="true"
                            />

                            <x-shop::form.control-group.error control-name="email" />
                        </x-shop::form.control-group>

                        <x-shop::form.control-group>
                            <x-shop::form.control-group.label>
                                @lang('shop::app.products.view.contact-us.phone-number')
                            </x-shop::form.control-group.label>

                            <x-shop::form.control-group.control
                                type="text"
                                name="contact"
                                rules="phone"
                                :value="old('contact')"
                                :label="trans('shop::app.products.view.contact-us.phone-number')"
                                :placeholder="trans('shop::app.products.view.contact-us.phone-number')"
                                :aria-label="trans('shop::app.products.view.contact-us.phone-number')"
                            />

                            <x-shop::form.control-group.error control-name="contact" />
                        </x-shop::form.control-group>

                        <x-shop::form.control-group>
                            <x-shop::form.control-group.label class="required">
                                @lang('shop::app.products.view.contact-us.desc')
                            </x-shop::form.control-group.label>

                            <x-shop::form.control-group.control
                                type="textarea"
                                name="message"
                                rules="required"
                                :label="trans('shop::app.products.view.contact-us.message')"
                                :placeholder="trans('shop::app.products.view.contact-us.describe-here')"
                                :aria-label="trans('shop::app.products.view.contact-us.message')"
                                aria-required="true"
                                rows="6"
                            />

                            <x-shop::form.control-group.error control-name="message" />
                        </x-shop::form.control-group>

                        @if (core()->getConfigData('customer.captcha.credentials.status'))
                            <x-shop::form.control-group class="mt-5">
                                {!! \Webkul\Customer\Facades\Captcha::render() !!}

                                <x-shop::form.control-group.error control-name="recaptcha_token" />
                            </x-shop::form.control-group>
                        @endif

                        <div class="mt-6 flex justify-end">
                            <button
                                type="submit"
                                class="primary-button rounded-2xl px-8 py-3 max-sm:rounded-lg max-sm:px-6 max-sm:py-2"
                            >
                                @lang('shop::app.products.view.contact-us.submit')
                            </button>
                        </div>
                    </x-shop::form>
                </x-slot>
            </x-shop::modal>
        </script>

        <script type="module">
            app.component('v-product', {
                template: '#v-product-template',

                data() {
                    return {
                        isWishlist: false,

                        isCustomer: '{{ auth()->guard('customer')->check() }}',

                        is_buy_now: 0,

                        isStoring: {
                            addToCart: false,

                            buyNow: false,
                        },
                    }
                },

                mounted() {
                    this.checkWishlistStatus();
                },

                methods: {
                    addToCart(params) {
                        const operation = this.is_buy_now ? 'buyNow' : 'addToCart';

                        this.isStoring[operation] = true;

                        let formData = new FormData(this.$refs.formData);

                        this.ensureQuantity(formData);

                        this.$axios.post('{{ route("shop.api.checkout.cart.store") }}', formData, {
                                headers: {
                                    'Content-Type': 'multipart/form-data'
                                }
                            })
                            .then(response => {
                                if (response.data.message) {
                                    this.$emitter.emit('update-mini-cart', response.data.data);

                                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });

                                    if (response.data.redirect) {
                                        window.location.href= response.data.redirect;
                                    }
                                } else {
                                    this.$emitter.emit('add-flash', { type: 'warning', message: response.data.data.message });
                                }

                                this.isStoring[operation] = false;
                            })
                            .catch(error => {
                                this.isStoring[operation] = false;

                                this.$emitter.emit('add-flash', { type: 'warning', message: error.response.data.message });
                            });
                    },

                    checkWishlistStatus() {
                        if (this.isCustomer) {
                            /**
                             * Fetches the wishlist items for the customer and checks whether the current
                             * product exists in the wishlist. If found, `isWishlist` is set to true;
                             * otherwise, it is set to false.
                             *
                             * This approach is used due to Full Page Cache (FPC) limitations. We cannot
                             * use a replacer here because `product_id` is dynamic, and the replacer
                             * cannot reliably detect it.
                             */
                            this.$axios.get('{{ route('shop.api.customers.account.wishlist.index') }}')
                                .then(response => {
                                    const wishlistItems = response.data.data || [];

                                    this.isWishlist = Boolean(wishlistItems.find(item => item.product.id == "{{ $product->id }}")?.product?.is_wishlist);
                                })
                                .catch(error => {});
                        }
                    },

                    addToWishlist() {
                        if (this.isCustomer) {
                            this.$axios.post('{{ route('shop.api.customers.account.wishlist.store') }}', {
                                    product_id: "{{ $product->id }}"
                                })
                                .then(response => {
                                    this.isWishlist = ! this.isWishlist;

                                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.data.message });
                                    this.$emitter.emit('wishlist-updated');
                                })
                                .catch(error => {});
                        } else {
                            window.location.href = "{{ route('shop.customer.session.index')}}";
                        }
                    },

                    addToCompare(productId) {
                        /**
                         * This will handle for customers.
                         */
                        if (this.isCustomer) {
                            this.$axios.post('{{ route("shop.api.compare.store") }}', {
                                    'product_id': productId
                                })
                                .then(response => {
                                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.data.message });
                                })
                                .catch(error => {
                                    if ([400, 422].includes(error.response.status)) {
                                        this.$emitter.emit('add-flash', { type: 'warning', message: error.response.data.data.message });

                                        return;
                                    }

                                    this.$emitter.emit('add-flash', { type: 'error', message: error.response.data.message});
                                });

                            return;
                        }

                        /**
                         * This will handle for guests.
                         */
                        let existingItems = this.getStorageValue(this.getCompareItemsStorageKey()) ?? [];

                        if (existingItems.length) {
                            if (! existingItems.includes(productId)) {
                                existingItems.push(productId);

                                this.setStorageValue(this.getCompareItemsStorageKey(), existingItems);

                                this.$emitter.emit('add-flash', { type: 'success', message: "@lang('shop::app.products.view.add-to-compare')" });
                            } else {
                                this.$emitter.emit('add-flash', { type: 'warning', message: "@lang('shop::app.products.view.already-in-compare')" });
                            }
                        } else {
                            this.setStorageValue(this.getCompareItemsStorageKey(), [productId]);

                            this.$emitter.emit('add-flash', { type: 'success', message: "@lang('shop::app.products.view.add-to-compare')" });
                        }
                    },

                    updateQty(quantity, id) {
                        this.isLoading = true;

                        let qty = {};

                        qty[id] = quantity;

                        this.$axios.put('{{ route('shop.api.checkout.cart.update') }}', { qty })
                            .then(response => {
                                if (response.data.message) {
                                    this.cart = response.data.data;
                                } else {
                                    this.$emitter.emit('add-flash', { type: 'warning', message: response.data.data.message });
                                }

                                this.isLoading = false;
                            }).catch(error => this.isLoading = false);
                    },

                    getCompareItemsStorageKey() {
                        return 'compare_items';
                    },

                    setStorageValue(key, value) {
                        localStorage.setItem(key, JSON.stringify(value));
                    },

                    getStorageValue(key) {
                        let value = localStorage.getItem(key);

                        if (value) {
                            value = JSON.parse(value);
                        }

                        return value;
                    },

                    scrollToReview() {
                        let accordianElement = document.querySelector('#review-accordian-button');

                        if (accordianElement) {
                            accordianElement.click();

                            accordianElement.scrollIntoView({
                                behavior: 'smooth'
                            });
                        }

                        let tabElement = document.querySelector('#review-tab-button');

                        if (tabElement) {
                            tabElement.click();

                            tabElement.scrollIntoView({
                                behavior: 'smooth'
                            });
                        }
                    },

                    ensureQuantity(formData) {
                        if (! formData.has('quantity')) {
                            formData.append('quantity', 1);
                        }
                    },
                },
            });
        </script>

        <script
            type="text/x-template"
            id="v-product-associations-template"
        >
            <div ref="carouselWrapper" class="min-h-[100px]">
                <template v-if="isVisible">
                    <!-- Related Products -->
                    <x-shop::products.carousel
                        :title="trans('shop::app.products.view.related-product-title')"
                        :src="route('shop.api.products.related.index', ['id' => $product->id])"
                    />

                    <!-- Up-sell Products -->
                    <x-shop::products.carousel
                        :title="trans('shop::app.products.view.up-sell-title')"
                        :src="route('shop.api.products.up-sell.index', ['id' => $product->id])"
                    />
                </template>
            </div>
        </script>

        <script type="module">
            app.component('v-product-associations', {
                template: '#v-product-associations-template',

                data() {
                    return {
                        isVisible: false,
                    };
                },

                mounted() {
                    if (! ('IntersectionObserver' in window)) {
                        this.isVisible = true;
                        return;
                    }

                    const observer = new IntersectionObserver(
                        (entries) => {
                            entries.forEach((entry) => {
                                if (entry.isIntersecting) {
                                    this.isVisible = true;
                                    observer.unobserve(entry.target);
                                }
                            });
                        },
                        { rootMargin: '400px 0px', threshold: 0 }
                    );

                    if (this.$refs.carouselWrapper) {
                        observer.observe(this.$refs.carouselWrapper);
                    } else {
                        this.isVisible = true;
                    }
                }
            });
        </script>

        @if (core()->getConfigData('customer.captcha.credentials.status'))
            {!! \Webkul\Customer\Facades\Captcha::renderJS() !!}
        @endif
    @endpushonce
</x-shop::layouts>

