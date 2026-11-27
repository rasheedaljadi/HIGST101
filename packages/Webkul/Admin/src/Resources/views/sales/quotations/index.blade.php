<x-admin::layouts>
    <!-- Page Title -->
    <x-slot:title>
        إدارة عروض الأسعار
    </x-slot>

    <!-- Header Section -->
    <div class="mb-5 flex items-center justify-between gap-4 max-sm:flex-wrap">
        <div>
            <h1 class="text-2xl font-black text-gray-900 dark:text-white flex items-center gap-2.5">
                <span class="icon-sales text-2xl text-blue-600"></span>
                إدارة عروض الأسعار
            </h1>
            <p class="text-xs text-gray-500 mt-1">
                إنشاء، تخصيص، وإدارة عروض الأسعار التفاوضية للعملاء وطباعتها بصيغة PDF معتمدة
            </p>
        </div>

        <div class="flex items-center gap-2.5">
            <!-- Create Quotation Button -->
            @if (bouncer()->hasPermission('sales.quotations.create'))
                <a
                    href="{{ route('admin.sales.quotations.create') }}"
                    class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white shadow-md transition-all hover:bg-blue-700 active:scale-95"
                >
                    <span class="icon-plus text-lg"></span>
                    إنشاء عرض سعر جديد
                </a>
            @endif

            <!-- Export Modal -->
            <x-admin::datagrid.export :src="route('admin.sales.quotations.index')" />
        </div>
    </div>

    @php
        $defaultStats = $stats ?? [
            'total'               => 0,
            'accepted'            => 0,
            'pending'             => 0,
            'sum_total'           => 0,
            'formatted_sum_total' => '0',
        ];
    @endphp

    <!-- Reactive Live KPI Summary Component (Disappears when 0 quotations) -->
    <v-quotations-stats
        :initial-stats="{{ json_encode($defaultStats) }}"
        stats-url="{{ route('admin.sales.quotations.stats') }}"
    ></v-quotations-stats>

    <!-- DataGrid Container -->
    <div class="rounded-xl border border-gray-200/80 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900 overflow-hidden">
        <x-admin::datagrid :src="route('admin.sales.quotations.index')" />
    </div>

    @pushOnce('scripts')
        <script type="text/x-template" id="v-quotations-stats-template">
            <transition
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="transform opacity-0 -translate-y-2"
                enter-to-class="transform opacity-100 translate-y-0"
                leave-active-class="transition duration-200 ease-in"
                leave-from-class="transform opacity-100 translate-y-0"
                leave-to-class="transform opacity-0 -translate-y-2"
            >
                <div v-if="stats && stats.total > 0" class="mb-5 grid grid-cols-4 gap-4 max-lg:grid-cols-2 max-sm:grid-cols-1">
                    <!-- Stat 1: Total Quotations -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900 transition-all hover:shadow-md">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="text-xs font-bold text-gray-500 block mb-1">إجمالي عروض الأسعار</span>
                                <span class="text-2xl font-black text-gray-900 dark:text-white">@{{ stats.total }}</span>
                            </div>
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-900/40 dark:text-blue-300">
                                <span class="icon-file text-2xl"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Stat 2: Accepted & Converted -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900 transition-all hover:shadow-md">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="text-xs font-bold text-emerald-600 block mb-1">العروض المعتمدة / المقبولة</span>
                                <span class="text-2xl font-black text-emerald-600 dark:text-emerald-400">@{{ stats.accepted }}</span>
                            </div>
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-900/40 dark:text-emerald-300">
                                <span class="icon-done text-2xl"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Stat 3: Pending / Draft -->
                    <div class="rounded-xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900 transition-all hover:shadow-md">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="text-xs font-bold text-amber-600 block mb-1">عروض قيد المراجعة / مسودة</span>
                                <span class="text-2xl font-black text-amber-600 dark:text-amber-400">@{{ stats.pending }}</span>
                            </div>
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-900/40 dark:text-amber-300">
                                <span class="icon-clock text-2xl"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Stat 4: Total Value -->
                    <div class="rounded-xl border border-blue-200 bg-gradient-to-br from-blue-50/50 to-white p-4 shadow-sm dark:border-blue-900/60 dark:from-gray-900 dark:to-gray-800 transition-all hover:shadow-md">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="text-xs font-bold text-gray-500 block mb-1">إجمالي قيمة العروض</span>
                                <span class="text-2xl font-black text-blue-700 dark:text-blue-400">
                                    @{{ stats.formatted_sum_total || stats.sum_total }}
                                </span>
                            </div>
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-200">
                                <span class="icon-dollar text-2xl"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </transition>
        </script>

        <script type="module">
            app.component('v-quotations-stats', {
                template: '#v-quotations-stats-template',

                props: {
                    initialStats: {
                        type: Object,
                        default: () => ({ total: 0, accepted: 0, pending: 0, sum_total: 0, formatted_sum_total: '0' })
                    },
                    statsUrl: {
                        type: String,
                        required: true
                    }
                },

                data() {
                    return {
                        stats: this.initialStats
                    };
                },

                mounted() {
                    this.$emitter.on('change-datagrid', (data) => {
                        if (data && data.available && typeof data.available.meta?.total !== 'undefined') {
                            if (data.available.meta.total === 0) {
                                this.stats.total = 0;
                                return;
                            }
                            this.fetchStats();
                        }
                    });
                },

                methods: {
                    fetchStats() {
                        this.$axios.get(this.statsUrl)
                            .then(response => {
                                this.stats = response.data;
                            })
                            .catch(() => {});
                    }
                }
            });
        </script>
    @endPushOnce
</x-admin::layouts>
