<?php

namespace Webkul\Admin\Http\Controllers\Sales;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Webkul\Admin\DataGrids\Sales\QuotationDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Core\Repositories\CurrencyRepository;
use Webkul\Core\Repositories\ExchangeRateRepository;
use Webkul\Core\Traits\PDFHandler;
use Webkul\Customer\Repositories\CustomerRepository;
use Webkul\Product\Facades\ProductImage;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Sales\Repositories\QuotationItemRepository;
use Webkul\Sales\Repositories\QuotationRepository;

class QuotationController extends Controller
{
    use PDFHandler;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected QuotationRepository $quotationRepository,
        protected QuotationItemRepository $quotationItemRepository,
        protected CustomerRepository $customerRepository,
        protected ProductRepository $productRepository
    ) {}

    /**
     * Display a listing of the resource.
     *
     * @return View|JsonResponse
     */
    public function index()
    {
        if (request()->ajax()) {
            return datagrid(QuotationDataGrid::class)->process();
        }

        $sumTotal = (float) $this->quotationRepository->getModel()->sum('base_grand_total');

        $stats = [
            'total' => $this->quotationRepository->count(),
            'accepted' => $this->quotationRepository->getModel()->whereIn('status', ['accepted', 'converted'])->count(),
            'pending' => $this->quotationRepository->getModel()->whereIn('status', ['draft', 'sent'])->count(),
            'sum_total' => $sumTotal,
            'formatted_sum_total' => core()->formatPrice($sumTotal, core()->getBaseCurrencyCode()),
        ];

        return view('admin::sales.quotations.index', compact('stats'));
    }

    /**
     * Return live statistics JSON.
     */
    public function stats(): JsonResponse
    {
        $sumTotal = (float) $this->quotationRepository->getModel()->sum('base_grand_total');

        return new JsonResponse([
            'total' => $this->quotationRepository->count(),
            'accepted' => $this->quotationRepository->getModel()->whereIn('status', ['accepted', 'converted'])->count(),
            'pending' => $this->quotationRepository->getModel()->whereIn('status', ['draft', 'sent'])->count(),
            'sum_total' => $sumTotal,
            'formatted_sum_total' => core()->formatPrice($sumTotal, core()->getBaseCurrencyCode()),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return View
     */
    public function create()
    {
        $currencies = $this->getCurrenciesWithRates();
        $baseCurrency = core()->getBaseCurrencyCode();

        return view('admin::sales.quotations.create', compact('currencies', 'baseCurrency'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return RedirectResponse
     */
    public function store(Request $request)
    {
        $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'nullable|string|max:50',
            'customer_email' => 'nullable|email|max:255',
            'items' => 'required|array|min:1',
            'items.*.name' => 'required|string',
            'items.*.qty' => 'required|numeric|min:1',
            'items.*.custom_price' => 'required|numeric|min:0',
        ]);

        $quotation = $this->quotationRepository->create($request->all());

        if ($request->ajax() || $request->wantsJson()) {
            return new JsonResponse([
                'message' => 'تم إنشاء عرض السعر بنجاح برقم: '.$quotation->quotation_number,
                'redirect_url' => route('admin.sales.quotations.view', $quotation->id),
                'data' => $quotation,
            ]);
        }

        session()->flash('success', 'تم إنشاء عرض السعر بنجاح برقم: '.$quotation->quotation_number);

        return redirect()->route('admin.sales.quotations.view', $quotation->id);
    }

    /**
     * Show the view for the specified resource.
     *
     * @return View
     */
    public function view(int $id)
    {
        $quotation = $this->quotationRepository->with(['items', 'customer', 'user', 'order'])->findOrFail($id);

        return view('admin::sales.quotations.view', compact('quotation'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return View
     */
    public function edit(int $id)
    {
        $quotation = $this->quotationRepository->with('items')->findOrFail($id);
        $currencies = $this->getCurrenciesWithRates();
        $baseCurrency = core()->getBaseCurrencyCode();

        return view('admin::sales.quotations.edit', compact('quotation', 'currencies', 'baseCurrency'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @return RedirectResponse|JsonResponse
     */
    public function update(Request $request, int $id)
    {
        $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'nullable|string|max:50',
            'customer_email' => 'nullable|email|max:255',
            'items' => 'required|array|min:1',
            'items.*.name' => 'required|string',
            'items.*.qty' => 'required|numeric|min:1',
            'items.*.custom_price' => 'required|numeric|min:0',
        ]);

        $quotation = $this->quotationRepository->update($request->all(), $id);

        if ($request->ajax() || $request->wantsJson()) {
            return new JsonResponse([
                'message' => 'تم تحديث عرض السعر بنجاح.',
                'redirect_url' => route('admin.sales.quotations.view', $quotation->id),
                'data' => $quotation,
            ]);
        }

        session()->flash('success', 'تم تحديث عرض السعر بنجاح.');

        return redirect()->route('admin.sales.quotations.view', $quotation->id);
    }

    /**
     * Print and download the quotation as PDF.
     *
     * @return Response
     */
    public function printQuotation(int $id)
    {
        $quotation = $this->quotationRepository->with(['items', 'customer'])->findOrFail($id);

        return $this->downloadPDF(
            view('admin::sales.quotations.pdf', compact('quotation'))->render(),
            'quotation-'.$quotation->quotation_number
        );
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return JsonResponse|RedirectResponse
     */
    public function delete(int $id)
    {
        try {
            $this->quotationRepository->delete($id);

            if (request()->ajax()) {
                return new JsonResponse(['message' => 'تم حذف عرض السعر بنجاح.']);
            }

            session()->flash('success', 'تم حذف عرض السعر بنجاح.');

            return redirect()->route('admin.sales.quotations.index');
        } catch (\Exception $e) {
            if (request()->ajax()) {
                return new JsonResponse(['message' => $e->getMessage()], 400);
            }

            session()->flash('error', $e->getMessage());

            return redirect()->back();
        }
    }

    /**
     * AJAX search for registered customers.
     *
     * @return JsonResponse
     */
    public function searchCustomers(Request $request)
    {
        $query = trim($request->input('query', ''));

        if (empty($query)) {
            return new JsonResponse([]);
        }

        $customers = $this->customerRepository->getModel()
            ->where('status', 1)
            ->where(function ($q) use ($query) {
                $q->where('first_name', 'LIKE', "%{$query}%")
                    ->orWhere('last_name', 'LIKE', "%{$query}%")
                    ->orWhere('email', 'LIKE', "%{$query}%")
                    ->orWhere('phone', 'LIKE', "%{$query}%");
            })
            ->with('addresses')
            ->limit(15)
            ->get();

        $results = $customers->map(function ($c) {
            $defaultAddress = $c->addresses->first();
            $addressText = $defaultAddress ? implode(', ', array_filter([
                $defaultAddress->address,
                $defaultAddress->city,
                $defaultAddress->state,
            ])) : '';

            return [
                'id' => $c->id,
                'name' => $c->name,
                'email' => $c->email,
                'phone' => $c->phone,
                'company' => $defaultAddress?->company_name ?? '',
                'address' => $addressText,
            ];
        });

        return new JsonResponse($results);
    }

    /**
     * AJAX search for products with images and variants.
     *
     * @return JsonResponse
     */
    public function searchProducts(Request $request)
    {
        $query = trim($request->input('query', ''));

        $productFlatModel = app('Webkul\Product\Repositories\ProductFlatRepository')->getModel();
        $flatsQuery = $productFlatModel
            ->where('status', 1)
            ->where('visible_individually', 1);

        if (! empty($query)) {
            $flatsQuery->where(function ($q) use ($query) {
                $q->where('sku', 'LIKE', "%{$query}%")
                    ->orWhere('name', 'LIKE', "%{$query}%");
            });
        } else {
            // When query is empty, prioritize current locale and fetch latest products
            $currentLocale = app()->getLocale() ?? 'ar';
            $flatsQuery->where(function ($q) use ($currentLocale) {
                $q->where('locale', $currentLocale)
                    ->orWhereNull('locale');
            });
        }

        $flats = $flatsQuery
            ->with(['product.variants', 'product.images'])
            ->orderBy('id', 'desc')
            ->limit(25)
            ->get();

        $results = [];
        $seenProductIds = [];

        $targetCurrency = $request->input('currency') ?: core()->getBaseCurrencyCode();

        foreach ($flats as $flat) {
            $product = $flat->product;
            if (! $product || isset($seenProductIds[$product->id])) {
                continue;
            }

            $seenProductIds[$product->id] = true;

            $imageUrl = '';
            try {
                $baseImage = ProductImage::getProductBaseImage($product);
                $imageUrl = $baseImage['small_image_url'] ?? $baseImage['medium_image_url'] ?? '';
            } catch (\Throwable $e) {
                $imageUrl = '';
            }

            $basePrice = (float) ($flat->price ?? $product->price);
            $convertedPrice = round((float) core()->convertPrice($basePrice, $targetCurrency), 2);
            $formattedPrice = core()->formatPrice($basePrice, $targetCurrency);

            $itemData = [
                'id' => $product->id,
                'sku' => $flat->sku ?? $product->sku,
                'name' => $flat->name ?? $product->name,
                'description' => strip_tags($flat->short_description ?? ''),
                'base_price' => $basePrice,
                'price' => $convertedPrice,
                'formatted_price' => $formattedPrice,
                'type' => $product->type,
                'image_url' => $imageUrl,
                'variants' => [],
            ];

            // If configurable, add variants
            if ($product->type === 'configurable') {
                foreach ($product->variants as $variant) {
                    $variantImageUrl = $imageUrl;
                    try {
                        $variantImage = ProductImage::getProductBaseImage($variant);
                        $variantImageUrl = $variantImage['small_image_url'] ?? $imageUrl;
                    } catch (\Throwable $e) {
                        $variantImageUrl = $imageUrl;
                    }

                    // Collect variant options labels
                    $optionsSummary = [];
                    if (! empty($variant->attribute_values)) {
                        foreach ($variant->attribute_values as $av) {
                            $attribute = $av->attribute;
                            if ($attribute && in_array($attribute->code, ['color', 'size', 'storage', 'ram', 'capacity', 'style'])) {
                                $option = $attribute->options?->where('id', $av->integer_value)->first();
                                if ($option) {
                                    $optionsSummary[] = [
                                        'attribute_name' => $attribute->admin_name,
                                        'attribute_code' => $attribute->code,
                                        'option_label' => $option->admin_name,
                                        'option_id' => $option->id,
                                    ];
                                }
                            }
                        }
                    }

                    $variantBasePrice = (float) $variant->price;
                    $variantConvertedPrice = round((float) core()->convertPrice($variantBasePrice, $targetCurrency), 2);
                    $variantFormattedPrice = core()->formatPrice($variantBasePrice, $targetCurrency);

                    $itemData['variants'][] = [
                        'id' => $variant->id,
                        'sku' => $variant->sku,
                        'name' => $variant->name,
                        'base_price' => $variantBasePrice,
                        'price' => $variantConvertedPrice,
                        'formatted_price' => $variantFormattedPrice,
                        'image_url' => $variantImageUrl,
                        'attributes' => $optionsSummary,
                    ];
                }
            }

            $results[] = $itemData;
        }

        return new JsonResponse($results);
    }

    /**
     * Get all active currencies with their exchange rates relative to base currency.
     */
    public function getCurrenciesWithRates(): array
    {
        $baseCurrency = core()->getBaseCurrencyCode();
        $currencies = app(CurrencyRepository::class)->all();
        $exchangeRepo = app(ExchangeRateRepository::class);

        $result = [];
        foreach ($currencies as $currency) {
            $rate = 1.0;
            if ($currency->code !== $baseCurrency) {
                $rateModel = $exchangeRepo->findOneWhere(['target_currency' => $currency->id]);
                $rate = ($rateModel && (float) $rateModel->rate > 0) ? (float) $rateModel->rate : 1.0;
            }

            $result[] = [
                'code' => $currency->code,
                'name' => $currency->name,
                'symbol' => $currency->symbol ?? $currency->code,
                'rate' => $rate,
            ];
        }

        return $result;
    }

    /**
     * Get conversion metadata for the given quotation:
     * Available customer addresses, shipping methods, and payment methods.
     */
    public function getConversionData(int $id): JsonResponse
    {
        $quotation = $this->quotationRepository->with(['items', 'customer.addresses'])->findOrFail($id);

        if ($quotation->status === 'converted' && $quotation->order_id) {
            return new JsonResponse([
                'success' => false,
                'message' => 'تم تحويل عرض السعر مسبقاً إلى الطلب #'.$quotation->order_id,
                'order_id' => $quotation->order_id,
                'order_url' => route('admin.sales.orders.view', $quotation->order_id),
            ], 400);
        }

        if ($quotation->status !== 'accepted') {
            return new JsonResponse([
                'success' => false,
                'message' => 'عفواً، لا يمكن تحويل عرض السعر إلا بعد اعتماده وقبوله من قبل العميل.',
            ], 400);
        }

        $customer = $quotation->customer;

        // Customer addresses
        $addresses = [];
        if ($customer && $customer->addresses) {
            foreach ($customer->addresses as $addr) {
                $addresses[] = [
                    'id' => $addr->id,
                    'first_name' => $addr->first_name,
                    'last_name' => $addr->last_name,
                    'name' => $addr->first_name.' '.$addr->last_name,
                    'company_name' => $addr->company_name,
                    'phone' => $addr->phone,
                    'address1' => $addr->address1,
                    'city' => $addr->city,
                    'state' => $addr->state,
                    'country' => $addr->country,
                    'postcode' => $addr->postcode,
                    'is_default' => (bool) $addr->default_address,
                ];
            }
        }

        // Default quotation address draft
        $defaultAddress = [
            'first_name' => $customer?->first_name ?: ($quotation->customer_name ?: ''),
            'last_name' => $customer?->last_name ?: '-',
            'company_name' => $quotation->customer_company ?: '',
            'phone' => $quotation->customer_phone ?: '',
            'email' => $quotation->customer_email ?: '',
            'address1' => $quotation->customer_address ?: 'العنوان الرئيسي',
            'city' => 'صنعاء',
            'state' => 'صنعاء',
            'country' => config('app.default_country') ?? 'YE',
            'postcode' => '00000',
        ];

        // Supported Payment methods
        $paymentMethods = [
            [
                'method' => 'cashondelivery',
                'method_title' => 'الدفع نقدياً عند الاستلام',
                'description' => 'الدفع نقداً عند استلام الشحنة من المندوب أو النقطة',
            ],
            [
                'method' => 'moneytransfer',
                'method_title' => 'تحويل بنكي أو حوالة صرافة',
                'description' => 'تحويل عبر الحسابات البنكية أو شبكات الصرافة المعتمدة',
            ],
        ];

        // Available Shipping methods
        $shippingMethods = [
            [
                'code' => 'homedelivery_flatrate',
                'title' => 'توصيل مباشر للعنوان أو المنزل',
                'description' => 'توصيل مباشر إلى عنوان العميل أو مقر الشركة',
                'rate' => (float) $quotation->shipping_amount,
            ],
            [
                'code' => 'deliverypoint_standard',
                'title' => 'استلام من نقطة تسليم أو فرع',
                'description' => 'استلام الشحنة مباشرة من أقرب مركز تسليم',
                'rate' => 0,
            ],
        ];

        return new JsonResponse([
            'success' => true,
            'quotation' => [
                'id' => $quotation->id,
                'quotation_number' => $quotation->quotation_number,
                'customer_name' => $quotation->customer_name,
                'customer_phone' => $quotation->customer_phone,
                'customer_email' => $quotation->customer_email,
                'customer_address' => $quotation->customer_address,
                'grand_total' => (float) $quotation->grand_total,
                'formatted_total' => core()->formatPrice($quotation->grand_total, 'USD'),
                'items_count' => $quotation->items->count(),
                'total_qty' => $quotation->items->sum('qty'),
            ],
            'addresses' => $addresses,
            'default_address' => $defaultAddress,
            'shipping_methods' => $shippingMethods,
            'payment_methods' => $paymentMethods,
        ]);
    }

    /**
     * Show dedicated conversion page to convert accepted quotation into an order.
     *
     * @return View|RedirectResponse
     */
    public function convert(int $id)
    {
        $quotation = $this->quotationRepository->with(['items', 'customer.addresses', 'user', 'order'])->findOrFail($id);

        if ($quotation->status === 'converted' && $quotation->order_id) {
            session()->flash('warning', 'عرض السعر هذا تم تحويله بالفعل إلى طلب مبيعات برقم #'.$quotation->order_id);

            return redirect()->route('admin.sales.orders.view', $quotation->order_id);
        }

        if ($quotation->status !== 'accepted') {
            session()->flash('error', 'عفواً، لا يمكن تحويل عرض السعر إلا بعد اعتماده وقبوله من قبل العميل.');

            return redirect()->route('admin.sales.quotations.view', $quotation->id);
        }

        $customer = $quotation->customer;

        $addresses = [];
        if ($customer && $customer->addresses) {
            foreach ($customer->addresses as $addr) {
                $addresses[] = [
                    'id' => $addr->id,
                    'first_name' => $addr->first_name,
                    'last_name' => $addr->last_name,
                    'name' => trim($addr->first_name.' '.$addr->last_name),
                    'company_name' => $addr->company_name,
                    'phone' => $addr->phone,
                    'address1' => $addr->address1,
                    'city' => $addr->city,
                    'state' => $addr->state,
                    'country' => $addr->country,
                    'postcode' => $addr->postcode,
                    'is_default' => (bool) $addr->default_address,
                ];
            }
        }

        $defaultAddress = [
            'first_name' => $customer?->first_name ?: ($quotation->customer_name ?: ''),
            'last_name' => $customer?->last_name ?: '-',
            'company_name' => $quotation->customer_company ?: '',
            'phone' => $quotation->customer_phone ?: '',
            'email' => $quotation->customer_email ?: '',
            'address1' => $quotation->customer_address ?: 'العنوان الرئيسي',
            'city' => 'صنعاء',
            'state' => 'صنعاء',
            'country' => config('app.default_country') ?? 'YE',
            'postcode' => '00000',
        ];

        $paymentMethods = [
            [
                'method' => 'cashondelivery',
                'method_title' => 'الدفع نقدياً عند الاستلام',
                'description' => 'الدفع نقداً عند استلام الشحنة من المندوب أو النقطة',
            ],
            [
                'method' => 'moneytransfer',
                'method_title' => 'تحويل بنكي أو حوالة صرافة',
                'description' => 'تحويل عبر الحسابات البنكية أو شبكات الصرافة المعتمدة',
            ],
        ];

        $shippingMethods = [
            [
                'code' => 'homedelivery_flatrate',
                'title' => 'توصيل مباشر للعنوان أو المنزل',
                'description' => 'توصيل مباشر إلى عنوان العميل أو مقر الشركة',
                'rate' => (float) $quotation->shipping_amount,
            ],
            [
                'code' => 'deliverypoint_standard',
                'title' => 'استلام من نقطة تسليم أو فرع',
                'description' => 'استلام الشحنة مباشرة من أقرب مركز تسليم',
                'rate' => 0,
            ],
        ];

        return view('admin::sales.quotations.convert', compact(
            'quotation',
            'addresses',
            'defaultAddress',
            'shippingMethods',
            'paymentMethods'
        ));
    }

    /**
     * Process conversion of accepted quotation to sales order.
     */
    public function convertToOrder(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $request->validate([
            'shipping_address.first_name' => 'required|string|max:100',
            'shipping_address.phone' => 'required|string|max:50',
            'shipping_address.address1' => 'required|string|max:255',
            'shipping_method' => 'required|string',
            'payment_method' => 'required|string',
        ]);

        try {
            $order = $this->quotationRepository->convertToOrder($id, $request->all());

            session()->flash('success', 'تم تحويل عرض السعر بنجاح وإنشاء طلب المبيعات رقم #'.$order->increment_id);

            if ($request->ajax() || $request->wantsJson()) {
                return new JsonResponse([
                    'success' => true,
                    'message' => 'تم تحويل عرض السعر بنجاح وإنشاء طلب المبيعات رقم #'.$order->increment_id,
                    'order_id' => $order->id,
                    'increment_id' => $order->increment_id,
                    'redirect_url' => route('admin.sales.orders.view', $order->id),
                ]);
            }

            return redirect()->route('admin.sales.orders.view', $order->id);
        } catch (\Exception $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return new JsonResponse([
                    'success' => false,
                    'message' => $e->getMessage() ?: 'حدث خطأ غير متوقع أثناء تحويل عرض السعر إلى طلب.',
                ], 400);
            }

            session()->flash('error', $e->getMessage());

            return redirect()->back()->withInput();
        }
    }
}
