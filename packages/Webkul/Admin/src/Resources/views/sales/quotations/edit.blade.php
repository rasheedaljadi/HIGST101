<x-admin::layouts>
    <!-- Title of the page -->
    <x-slot:title>
        تعديل عرض السعر #{{ $quotation->quotation_number }}
    </x-slot>

    <!-- Page Header -->
    <div class="flex items-center justify-between gap-4 max-sm:flex-wrap mb-4">
        <div class="grid gap-1">
            <h1 class="text-xl font-bold leading-6 text-gray-800 dark:text-white">
                تعديل عرض السعر #{{ $quotation->quotation_number }}
            </h1>
            <p class="text-xs text-gray-500">
                تعديل وتحديث بنود وتفاصيل عرض السعر
            </p>
        </div>

        <div class="flex items-center gap-2">
            <!-- View Quotation -->
            <a
                href="{{ route('admin.sales.quotations.view', $quotation->id) }}"
                class="secondary-button flex items-center gap-1.5"
            >
                <span class="icon-view text-base"></span>
                عرض تفاصيل العرض
            </a>

            <!-- Back Button -->
            <a
                href="{{ route('admin.sales.quotations.index') }}"
                class="transparent-button hover:bg-gray-200 dark:text-white dark:hover:bg-gray-800 flex items-center gap-1.5"
            >
                <span class="icon-arrow-right text-lg"></span>
                رجوع
            </a>
        </div>
    </div>

    <!-- Quotation Form Partial -->
    @include('admin::sales.quotations.form', [
        'actionUrl'    => route('admin.sales.quotations.update', $quotation->id),
        'method'       => 'put',
        'quotation'    => $quotation,
        'currencies'   => $currencies ?? null,
        'baseCurrency' => $baseCurrency ?? null,
    ])
</x-admin::layouts>
