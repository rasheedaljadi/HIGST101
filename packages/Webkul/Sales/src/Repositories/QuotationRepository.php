<?php

namespace Webkul\Sales\Repositories;

use Illuminate\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Core\Eloquent\Repository;
use Webkul\Core\Repositories\CurrencyRepository;
use Webkul\Core\Repositories\ExchangeRateRepository;
use Webkul\Customer\Repositories\CustomerAddressRepository;
use Webkul\Customer\Repositories\CustomerGroupRepository;
use Webkul\Customer\Repositories\CustomerRepository;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Sales\Contracts\Order;
use Webkul\Sales\Contracts\Quotation;

class QuotationRepository extends Repository
{
    /**
     * Create a new repository instance.
     *
     * @return void
     */
    public function __construct(
        protected QuotationItemRepository $quotationItemRepository,
        Container $container
    ) {
        parent::__construct($container);
    }

    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return 'Webkul\Sales\Contracts\Quotation';
    }

    /**
     * Generate unique quotation number (e.g., QUO-2026-0001).
     */
    public function generateQuotationNumber(): string
    {
        $year = date('Y');
        $prefix = "QUO-{$year}-";

        $lastQuotation = $this->model
            ->where('quotation_number', 'LIKE', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        if (! $lastQuotation) {
            return $prefix.'0001';
        }

        $lastNumber = (int) substr($lastQuotation->quotation_number, strlen($prefix));
        $nextNumber = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT);

        return $prefix.$nextNumber;
    }

    /**
     * Create quotation along with items.
     */
    public function create(array $data)
    {
        DB::beginTransaction();

        try {
            if (empty($data['quotation_number'])) {
                $data['quotation_number'] = $this->generateQuotationNumber();
            }

            // Defaults
            $data['status'] = $data['status'] ?? 'pending';
            $data['user_id'] = auth()->guard('admin')->user()?->id ?? ($data['user_id'] ?? null);
            $data['channel_id'] = $data['channel_id'] ?? core()->getCurrentChannel()->id;
            $data['currency_code'] = $data['currency_code'] ?? core()->getBaseCurrencyCode();
            $data['currency_rate'] = $this->resolveCurrencyRate($data['currency_code']);

            // Resolve or automatically create customer from quotation details
            $this->resolveOrCreateCustomer($data);

            // Process items & compute totals
            $items = $data['items'] ?? [];
            $totalQty = 0;
            $subTotal = 0;

            foreach ($items as $item) {
                $qty = max(1, (int) ($item['qty'] ?? 1));
                $customPrice = (float) ($item['custom_price'] ?? ($item['price'] ?? 0));
                $itemTotal = $customPrice * $qty;

                $totalQty += $qty;
                $subTotal += $itemTotal;
            }

            $discountAmount = (float) ($data['discount_amount'] ?? 0);
            $shippingAmount = (float) ($data['shipping_amount'] ?? 0);
            $taxAmount = (float) ($data['tax_amount'] ?? 0);
            $grandTotal = max(0, $subTotal - $discountAmount + $shippingAmount + $taxAmount);

            $data['total_qty'] = $totalQty;
            $data['sub_total'] = $subTotal;
            $data['base_sub_total'] = $subTotal / $data['currency_rate'];
            $data['discount_amount'] = $discountAmount;
            $data['base_discount_amount'] = $discountAmount / $data['currency_rate'];
            $data['shipping_amount'] = $shippingAmount;
            $data['base_shipping_amount'] = $shippingAmount / $data['currency_rate'];
            $data['tax_amount'] = $taxAmount;
            $data['base_tax_amount'] = $taxAmount / $data['currency_rate'];
            $data['grand_total'] = $grandTotal;
            $data['base_grand_total'] = $grandTotal / $data['currency_rate'];

            $quotation = parent::create($data);

            // Create items
            foreach ($items as $item) {
                $qty = max(1, (int) ($item['qty'] ?? 1));
                $price = (float) ($item['price'] ?? 0);
                $customPrice = (float) ($item['custom_price'] ?? $price);
                $itemTotal = $customPrice * $qty;

                $this->quotationItemRepository->create([
                    'quotation_id' => $quotation->id,
                    'product_id' => $item['product_id'] ?? null,
                    'sku' => $item['sku'] ?? null,
                    'name' => $item['name'] ?? '',
                    'description' => $item['description'] ?? null,
                    'image_url' => $item['image_url'] ?? null,
                    'qty' => $qty,
                    'price' => $price,
                    'base_price' => $price / $data['currency_rate'],
                    'custom_price' => $customPrice,
                    'base_custom_price' => $customPrice / $data['currency_rate'],
                    'total' => $itemTotal,
                    'base_total' => $itemTotal / $data['currency_rate'],
                    'additional' => is_array($item['additional'] ?? null) ? $item['additional'] : json_decode($item['additional'] ?? '[]', true),
                ]);
            }

            DB::commit();

            return $quotation;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Update quotation along with items.
     */
    public function update(array $data, $id, $attribute = 'id')
    {
        DB::beginTransaction();

        try {
            $quotation = $this->findOrFail($id);

            $currencyCode = $data['currency_code'] ?? $quotation->currency_code ?? core()->getBaseCurrencyCode();
            $data['currency_code'] = $currencyCode;
            $data['currency_rate'] = $this->resolveCurrencyRate($currencyCode);

            // Resolve or automatically create customer from quotation details
            $this->resolveOrCreateCustomer($data);

            if (isset($data['items'])) {
                // Delete existing items and recreate
                $this->quotationItemRepository->deleteWhere(['quotation_id' => $quotation->id]);

                $items = $data['items'];
                $totalQty = 0;
                $subTotal = 0;

                foreach ($items as $item) {
                    $qty = max(1, (int) ($item['qty'] ?? 1));
                    $customPrice = (float) ($item['custom_price'] ?? ($item['price'] ?? 0));
                    $itemTotal = $customPrice * $qty;

                    $totalQty += $qty;
                    $subTotal += $itemTotal;
                }

                $discountAmount = (float) ($data['discount_amount'] ?? $quotation->discount_amount ?? 0);
                $shippingAmount = (float) ($data['shipping_amount'] ?? $quotation->shipping_amount ?? 0);
                $taxAmount = (float) ($data['tax_amount'] ?? $quotation->tax_amount ?? 0);
                $grandTotal = max(0, $subTotal - $discountAmount + $shippingAmount + $taxAmount);

                $data['total_qty'] = $totalQty;
                $data['sub_total'] = $subTotal;
                $data['base_sub_total'] = $subTotal / $data['currency_rate'];
                $data['discount_amount'] = $discountAmount;
                $data['base_discount_amount'] = $discountAmount / $data['currency_rate'];
                $data['shipping_amount'] = $shippingAmount;
                $data['base_shipping_amount'] = $shippingAmount / $data['currency_rate'];
                $data['tax_amount'] = $taxAmount;
                $data['base_tax_amount'] = $taxAmount / $data['currency_rate'];
                $data['grand_total'] = $grandTotal;
                $data['base_grand_total'] = $grandTotal / $data['currency_rate'];

                foreach ($items as $item) {
                    $qty = max(1, (int) ($item['qty'] ?? 1));
                    $price = (float) ($item['price'] ?? 0);
                    $customPrice = (float) ($item['custom_price'] ?? $price);
                    $itemTotal = $customPrice * $qty;

                    $this->quotationItemRepository->create([
                        'quotation_id' => $quotation->id,
                        'product_id' => $item['product_id'] ?? null,
                        'sku' => $item['sku'] ?? null,
                        'name' => $item['name'] ?? '',
                        'description' => $item['description'] ?? null,
                        'image_url' => $item['image_url'] ?? null,
                        'qty' => $qty,
                        'price' => $price,
                        'base_price' => $price / $data['currency_rate'],
                        'custom_price' => $customPrice,
                        'base_custom_price' => $customPrice / $data['currency_rate'],
                        'total' => $itemTotal,
                        'base_total' => $itemTotal / $data['currency_rate'],
                        'additional' => is_array($item['additional'] ?? null) ? $item['additional'] : json_decode($item['additional'] ?? '[]', true),
                    ]);
                }
            }

            $quotation = parent::update($data, $id);

            DB::commit();

            return $quotation;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Resolve currency rate for the given currency code relative to base currency.
     */
    public function resolveCurrencyRate(?string $currencyCode): float
    {
        $baseCurrency = core()->getBaseCurrencyCode();
        if (empty($currencyCode) || $currencyCode === $baseCurrency) {
            return 1.0;
        }

        $currency = app(CurrencyRepository::class)->findOneByField('code', $currencyCode);
        if (! $currency) {
            return 1.0;
        }

        $rateModel = app(ExchangeRateRepository::class)->findOneWhere(['target_currency' => $currency->id]);

        return ($rateModel && (float) $rateModel->rate > 0) ? (float) $rateModel->rate : 1.0;
    }

    /**
     * Resolve existing customer or automatically create a customer record from quotation data.
     */
    public function resolveOrCreateCustomer(array &$data): void
    {
        $channelId = $data['channel_id'] ?? core()->getCurrentChannel()->id;
        $customerRepo = app(CustomerRepository::class);
        $customerAddressRepo = app(CustomerAddressRepository::class);

        // If customer_id is provided and valid, verify existence
        if (! empty($data['customer_id'])) {
            $existing = $customerRepo->find($data['customer_id']);
            if ($existing) {
                $data['is_manual_customer'] = false;

                // Sync customer data back to quotation fields for consistency
                $data['customer_name'] = ! empty($data['customer_name']) ? $data['customer_name'] : $existing->name;
                $data['customer_email'] = ! empty($data['customer_email']) ? $data['customer_email'] : $existing->email;
                $data['customer_phone'] = ! empty($data['customer_phone']) ? $data['customer_phone'] : $existing->phone;

                return;
            }
        }

        $customerName = trim($data['customer_name'] ?? '');
        if (empty($customerName)) {
            return;
        }

        $email = ! empty($data['customer_email']) ? trim($data['customer_email']) : null;
        $phone = ! empty($data['customer_phone']) ? trim($data['customer_phone']) : null;
        $address = ! empty($data['customer_address']) ? trim($data['customer_address']) : null;
        $company = ! empty($data['customer_company']) ? trim($data['customer_company']) : null;

        // 1. Try finding existing customer by email in this channel
        $customer = null;
        if (! empty($email)) {
            $customer = $customerRepo->getModel()
                ->where('channel_id', $channelId)
                ->where('email', $email)
                ->first();
        }

        // 2. Try finding existing customer by phone if not found by email
        if (! $customer && ! empty($phone)) {
            $customer = $customerRepo->getModel()
                ->where('channel_id', $channelId)
                ->where('phone', $phone)
                ->first();
        }

        // 3. If customer does not exist, create a new customer record
        if (! $customer) {
            $parts = preg_split('/\s+/', $customerName, 2);
            $firstName = $parts[0] ?? $customerName;
            $lastName = ! empty($parts[1]) ? $parts[1] : '-';

            $defaultGroup = app(CustomerGroupRepository::class)->findOneWhere(['code' => 'general']);
            $customerGroupId = $defaultGroup ? $defaultGroup->id : 1;

            $customerData = [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'phone' => $phone,
                'gender' => 'Other',
                'channel_id' => $channelId,
                'customer_group_id' => $customerGroupId,
                'is_verified' => 1,
                'status' => 1,
                'password' => bcrypt(Str::random(16)),
            ];

            $customer = $customerRepo->create($customerData);
        }

        if ($customer) {
            $data['customer_id'] = $customer->id;
            $data['is_manual_customer'] = false;

            // 4. Create customer address if address or company is provided and no address exists yet
            if (! empty($address) || ! empty($company)) {
                $existingAddress = $customerAddressRepo->findOneWhere([
                    'customer_id' => $customer->id,
                    'address_type' => 'customer',
                ]);

                if (! $existingAddress) {
                    $customerAddressRepo->create([
                        'customer_id' => $customer->id,
                        'address_type' => 'customer',
                        'first_name' => $customer->first_name,
                        'last_name' => $customer->last_name,
                        'company_name' => $company,
                        'address1' => $address ?: 'العنوان الرئيسي',
                        'city' => 'صنعاء',
                        'country' => config('app.default_country') ?? 'YE',
                        'phone' => $phone ?: $customer->phone,
                        'default_address' => 1,
                    ]);
                }
            }
        }
    }

    /**
     * Convert an accepted quotation into a full sales order.
     *
     * @param  Quotation|int  $quotationOrId
     * @return Order
     *
     * @throws \Exception
     */
    public function convertToOrder($quotationOrId, array $checkoutData)
    {
        $quotation = is_numeric($quotationOrId) ? $this->findOrFail($quotationOrId) : $quotationOrId;

        if ($quotation->status === 'converted' && $quotation->order_id) {
            throw new \Exception('عرض السعر هذا تم تحويله بالفعل إلى طلب مبيعات برقم #'.$quotation->order_id);
        }

        if ($quotation->status !== 'accepted') {
            throw new \Exception('لا يمكن تحويل عرض السعر إلا إذا كانت حالته "معتمد ومقبول".');
        }

        DB::beginTransaction();

        try {
            $customer = $quotation->customer;
            $customerFirstName = $customer ? $customer->first_name : 'العميل';
            $customerLastName = $customer ? $customer->last_name : ($quotation->customer_name ?: '-');

            if (! $customer && ! empty($quotation->customer_name)) {
                $nameParts = preg_split('/\s+/', trim($quotation->customer_name), 2);
                $customerFirstName = $nameParts[0] ?? $quotation->customer_name;
                $customerLastName = $nameParts[1] ?? '-';
            }

            // Shipping & Billing Address formatting
            $shippingInput = $checkoutData['shipping_address'] ?? [];
            $billingInput = ! empty($checkoutData['use_for_shipping']) || empty($checkoutData['billing_address'])
                ? $shippingInput
                : $checkoutData['billing_address'];

            $shippingAddress = [
                'first_name' => $shippingInput['first_name'] ?? $customerFirstName,
                'last_name' => $shippingInput['last_name'] ?? $customerLastName,
                'email' => $shippingInput['email'] ?? ($quotation->customer_email ?: 'guest@higest.store'),
                'phone' => $shippingInput['phone'] ?? ($quotation->customer_phone ?: ''),
                'company_name' => $shippingInput['company_name'] ?? ($quotation->customer_company ?: null),
                'address1' => $shippingInput['address1'] ?? ($quotation->customer_address ?: 'العنوان الرئيسي'),
                'city' => $shippingInput['city'] ?? 'صنعاء',
                'state' => $shippingInput['state'] ?? 'صنعاء',
                'country' => $shippingInput['country'] ?? (config('app.default_country') ?? 'YE'),
                'postcode' => $shippingInput['postcode'] ?? '00000',
            ];

            $billingAddress = [
                'first_name' => $billingInput['first_name'] ?? $shippingAddress['first_name'],
                'last_name' => $billingInput['last_name'] ?? $shippingAddress['last_name'],
                'email' => $billingInput['email'] ?? $shippingAddress['email'],
                'phone' => $billingInput['phone'] ?? $shippingAddress['phone'],
                'company_name' => $billingInput['company_name'] ?? $shippingAddress['company_name'],
                'address1' => $billingInput['address1'] ?? $shippingAddress['address1'],
                'city' => $billingInput['city'] ?? $shippingAddress['city'],
                'state' => $billingInput['state'] ?? $shippingAddress['state'],
                'country' => $billingInput['country'] ?? $shippingAddress['country'],
                'postcode' => $billingInput['postcode'] ?? $shippingAddress['postcode'],
            ];

            // Shipping Method Details
            $shippingMethodCode = $checkoutData['shipping_method'] ?? 'homedelivery_flatrate';
            $shippingMethodTitle = $checkoutData['shipping_method_title'] ?? 'التوصيل المنزلي';
            $shippingAmount = isset($checkoutData['shipping_amount']) ? (float) $checkoutData['shipping_amount'] : (float) $quotation->shipping_amount;

            // Payment Method Details
            $paymentMethodCode = $checkoutData['payment_method'] ?? 'cashondelivery';
            $paymentMethodTitle = $checkoutData['payment_method_title'] ?? 'الدفع عند الاستلام';

            // Items conversion
            $orderItems = [];
            $totalQty = 0;
            $subTotal = 0;

            foreach ($quotation->items as $qItem) {
                $qty = (int) $qItem->qty;
                $price = (float) $qItem->custom_price;
                $itemTotal = $price * $qty;

                $totalQty += $qty;
                $subTotal += $itemTotal;

                $product = $qItem->product_id ? app(ProductRepository::class)->find($qItem->product_id) : null;
                $productType = $product ? get_class($product) : 'Webkul\Product\Models\Product';

                $orderItems[] = [
                    'product_id' => $qItem->product_id,
                    'product_type' => $productType,
                    'sku' => $qItem->sku ?: 'SKU-'.$qItem->id,
                    'type' => $product ? $product->type : 'simple',
                    'name' => $qItem->name,
                    'weight' => $product ? (float) $product->weight : 0,
                    'total_weight' => $product ? ((float) $product->weight * $qty) : 0,
                    'qty_ordered' => $qty,
                    'price' => $price,
                    'price_incl_tax' => $price,
                    'base_price' => $price,
                    'base_price_incl_tax' => $price,
                    'total' => $itemTotal,
                    'total_incl_tax' => $itemTotal,
                    'base_total' => $itemTotal,
                    'base_total_incl_tax' => $itemTotal,
                    'tax_percent' => 0,
                    'tax_amount' => 0,
                    'base_tax_amount' => 0,
                    'discount_percent' => 0,
                    'discount_amount' => (float) $qItem->discount_amount,
                    'base_discount_amount' => (float) $qItem->discount_amount,
                    'additional' => is_array($qItem->additional) ? $qItem->additional : (json_decode($qItem->additional, true) ?: []),
                ];
            }

            $discountAmount = (float) $quotation->discount_amount;
            $taxAmount = (float) $quotation->tax_amount;
            $grandTotal = max(0, $subTotal - $discountAmount + $shippingAmount + $taxAmount);

            $channel = $quotation->channel ?: core()->getCurrentChannel();

            $orderData = [
                'is_guest' => $customer ? 0 : 1,
                'customer_id' => $customer?->id,
                'customer_type' => $customer ? get_class($customer) : null,
                'customer_email' => $shippingAddress['email'],
                'customer_first_name' => $customerFirstName,
                'customer_last_name' => $customerLastName,
                'channel_id' => $channel->id,
                'channel_name' => $channel->name,
                'channel_type' => get_class($channel),
                'total_item_count' => count($orderItems),
                'total_qty_ordered' => $totalQty,
                'base_currency_code' => 'USD',
                'channel_currency_code' => 'USD',
                'order_currency_code' => 'USD',
                'grand_total' => $grandTotal,
                'base_grand_total' => $grandTotal,
                'sub_total' => $subTotal,
                'base_sub_total' => $subTotal,
                'discount_amount' => $discountAmount,
                'base_discount_amount' => $discountAmount,
                'shipping_amount' => $shippingAmount,
                'base_shipping_amount' => $shippingAmount,
                'tax_amount' => $taxAmount,
                'base_tax_amount' => $taxAmount,
                'shipping_title' => $shippingMethodTitle,
                'shipping_method' => $shippingMethodCode,
                'shipping_address' => $shippingAddress,
                'billing_address' => $billingAddress,
                'payment' => [
                    'method' => $paymentMethodCode,
                    'method_title' => $paymentMethodTitle,
                ],
                'items' => $orderItems,
            ];

            $orderRepo = app(OrderRepository::class);
            $order = $orderRepo->create($orderData);

            // Update quotation status and link order
            $quotation->status = 'converted';
            $quotation->order_id = $order->id;
            $quotation->save();

            DB::commit();

            return $order;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }
}
