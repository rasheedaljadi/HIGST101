<x-admin::layouts>
    <!-- Title of the page -->
    <x-slot:title>
        إنشاء عرض سعر جديد
    </x-slot>

    <!-- Page Header -->
    <div class="flex items-center justify-between gap-4 max-sm:flex-wrap mb-4">
        <div class="grid gap-1">
            <h1 class="text-xl font-bold leading-6 text-gray-800 dark:text-white">
                إنشاء عرض سعر جديد
            </h1>
            <p class="text-xs text-gray-500">
                إنشاء وتجهيز عرض سعر احترافي قابل للطباعة والتصدير كملف PDF
            </p>
        </div>

        <!-- Back Button -->
        <a
            href="{{ route('admin.sales.quotations.index') }}"
            class="transparent-button hover:bg-gray-200 dark:text-white dark:hover:bg-gray-800 flex items-center gap-1.5"
        >
            <span class="icon-arrow-right text-lg"></span>
            رجوع
        </a>
    </div>

    <!-- Quotation Form Partial -->
    @include('admin::sales.quotations.form', [
        'actionUrl'    => route('admin.sales.quotations.store'),
        'method'       => 'post',
        'quotation'    => null,
        'currencies'   => $currencies ?? null,
        'baseCurrency' => $baseCurrency ?? null,
    ])
</x-admin::layouts>
