<?php

namespace Webkul\Shop\Http\Controllers\API;

use App\Models\AliExpressProductImport;
use App\Services\AliExpress\AliExpressFreightService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Webkul\CartRule\Exceptions\CouponUsageLimitExceededException;
use Webkul\Checkout\Facades\Cart;
use Webkul\Customer\Repositories\CustomerRepository;
use Webkul\DeliveryManagement\Models\DeliveryPoint;
use Webkul\DeliveryManagement\Services\GovernorateDeliveryValidator;
use Webkul\DeliveryManagement\Services\PaymentEligibilityChecker;
use Webkul\DeliveryManagement\Services\ShippingMethodAdapter;
use Webkul\Fulfillment\Models\ExternalVariantProjection;
use Webkul\Payment\Facades\Payment;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;
use Webkul\Shipping\Facades\Shipping;
use Webkul\Shop\Http\Requests\CartAddressRequest;
use Webkul\Shop\Http\Resources\CartResource;

class OnepageController extends APIController
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected OrderRepository $orderRepository,
        protected CustomerRepository $customerRepository,
        protected ShippingMethodAdapter $shippingMethodAdapter,
        protected GovernorateDeliveryValidator $governorateDeliveryValidator,
        protected PaymentEligibilityChecker $paymentEligibilityChecker
    ) {}

    /**
     * Return cart summary.
     */
    public function summary(): JsonResource
    {
        $cart = Cart::getCart();

        if ($cart) {
            Cart::collectTotals();
            $cart = Cart::getCart();
        }

        return new CartResource($cart);
    }

    /**
     * Store address.
     */
    public function storeAddress(CartAddressRequest $cartAddressRequest): JsonResource|Response
    {
        $params = $cartAddressRequest->all();

        if (
            ! auth()->guard('customer')->check()
            && ! Cart::getCart()->hasGuestCheckoutItems()
        ) {
            return new JsonResource([
                'redirect' => true,
                'data' => route('shop.customer.session.index'),
            ]);
        }

        if (Cart::hasError()) {
            return new JsonResource([
                'redirect' => true,
                'redirect_url' => route('shop.checkout.cart.index'),
            ]);
        }

        // Validate governorate state code for Yemen
        $shippingState = $params['shipping']['state'] ?? $params['billing']['state'] ?? null;
        if ($shippingState && ! $this->governorateDeliveryValidator->isValidStateCode($shippingState)) {
            return response()->json([
                'message' => 'المحافظة المحددة غير صالحة.',
                'errors' => [
                    'shipping.state' => ['المحافظة المحددة غير صالحة.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Handle delivery point snapshot if delivery_point_id is present
        $deliveryPointId = $params['shipping']['delivery_point_id'] ?? $params['billing']['delivery_point_id'] ?? null;
        if ($deliveryPointId && $shippingState) {
            try {
                $pointSnapshot = $this->governorateDeliveryValidator->validateDeliveryPoint($shippingState, (int) $deliveryPointId);
                $params['shipping']['additional']['delivery_point_id'] = (int) $deliveryPointId;
                $params['shipping']['additional']['delivery_point_snapshot'] = $pointSnapshot;
            } catch (ValidationException $e) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        Cart::saveAddresses($params);

        Cart::resetShippingMethod();

        $cart = Cart::getCart();

        Cart::collectTotals();

        if ($cart->haveStockableItems()) {
            if (! $rates = Shipping::collectRates()) {
                return new JsonResource([
                    'redirect' => true,
                    'redirect_url' => route('shop.checkout.cart.index'),
                ]);
            }

            return new JsonResource([
                'redirect' => false,
                'data' => $rates,
            ]);
        }

        return new JsonResource([
            'redirect' => false,
            'data' => Payment::getSupportedPaymentMethods(),
        ]);
    }

    /**
     * Store shipping method.
     *
     * @return Response
     */
    public function storeShippingMethod()
    {
        $validatedData = $this->validate(request(), [
            'shipping_method' => 'required',
            'delivery_point_id' => 'nullable|integer',
        ]);

        $cart = Cart::getCart();
        $stateCode = (string) ($cart?->shipping_address?->state ?? '');
        $shippingMethod = $validatedData['shipping_method'];

        // Validate governorate shipping rule
        if (! empty($stateCode) && ! $this->governorateDeliveryValidator->isDeliveryTypeEnabled($stateCode, $shippingMethod)) {
            return response()->json([
                'message' => 'طريقة التوصيل المحددة غير مفعلة في هذه المحافظة.',
                'errors' => [
                    'shipping_method' => ['طريقة التوصيل المحددة غير مفعلة في هذه المحافظة.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Validate delivery point if delivery point method chosen
        if ($this->shippingMethodAdapter->isDeliveryPoint($shippingMethod)) {
            $deliveryPointId = $validatedData['delivery_point_id'] ?? null;
            if (! $deliveryPointId && $cart?->shipping_address) {
                $additional = is_array($cart->shipping_address->additional)
                    ? $cart->shipping_address->additional
                    : json_decode($cart->shipping_address->additional ?? '[]', true);
                $deliveryPointId = $additional['delivery_point_id'] ?? null;
            }

            if (! $deliveryPointId) {
                $resolvedState = $this->governorateDeliveryValidator->resolveStateCode($stateCode);
                $defaultPoint = DeliveryPoint::where('is_active', true)
                    ->where('state_code', $resolvedState)
                    ->first();
                if ($defaultPoint) {
                    $deliveryPointId = $defaultPoint->id;
                }
            }

            try {
                $pointSnapshot = $this->governorateDeliveryValidator->validateDeliveryPoint($stateCode, $deliveryPointId ? (int) $deliveryPointId : null);
                if ($cart?->shipping_address) {
                    $additional = is_array($cart->shipping_address->additional)
                        ? $cart->shipping_address->additional
                        : json_decode($cart->shipping_address->additional ?? '[]', true);
                    $additional['delivery_point_id'] = (int) $deliveryPointId;
                    $additional['delivery_point_snapshot'] = $pointSnapshot;
                    $cart->shipping_address->additional = $additional;
                    $cart->shipping_address->save();
                }
            } catch (ValidationException $e) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        if (
            Cart::hasError()
            || ! $validatedData['shipping_method']
            || ! Cart::saveShippingMethod($validatedData['shipping_method'])
        ) {
            return response()->json([
                'redirect_url' => route('shop.checkout.cart.index'),
            ], Response::HTTP_FORBIDDEN);
        }

        Cart::collectTotals();

        $cart = Cart::getCart();
        $paymentMethodsData = Payment::getSupportedPaymentMethods();

        return response()->json([
            'payment_methods' => $paymentMethodsData['payment_methods'] ?? $paymentMethodsData,
            'cart' => (new CartResource($cart))->jsonSerialize(),
        ]);
    }

    /**
     * Store payment method.
     *
     * @return array|JsonResponse
     */
    public function storePaymentMethod()
    {
        $validatedData = $this->validate(request(), [
            'payment' => 'required',
        ]);

        $cart = Cart::getCart();
        $paymentMethod = $validatedData['payment']['method'] ?? '';

        // Point 2: Server-side check for payment eligibility (e.g. COD restrictions)
        if (! $this->paymentEligibilityChecker->isCartEligible($paymentMethod, $cart)) {
            $canonicalType = $this->shippingMethodAdapter->canonicalize($cart?->shipping_method ?? '');
            if (strtolower(trim($paymentMethod)) === 'cashondelivery') {
                $errorMsg = ($canonicalType === ShippingMethodAdapter::CANONICAL_DELIVERY_POINT)
                    ? 'الدفع عند الاستلام غير متاح عند الاستلام من نقاط التوصيل. يرجى اختيار وسيلة دفع إلكترونية أو تحويل.'
                    : 'الدفع عند الاستلام غير متاح في المحافظة المحددة.';
            } else {
                $errorMsg = 'طريقة الدفع المحددة غير متاحة للمحافظة أو طريقة التوصيل المختارة.';
            }

            return response()->json([
                'message' => $errorMsg,
                'errors' => [
                    'payment' => [$errorMsg],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (
            Cart::hasError()
            || ! $validatedData['payment']
            || ! Cart::savePaymentMethod($validatedData['payment'])
        ) {
            return response()->json([
                'redirect_url' => route('shop.checkout.cart.index'),
            ], Response::HTTP_FORBIDDEN);
        }

        Cart::collectTotals();

        $cart = Cart::getCart();

        return [
            'cart' => new CartResource($cart),
        ];
    }

    /**
     * Store order
     */
    public function storeOrder()
    {
        if (Cart::hasError()) {
            return new JsonResource([
                'redirect' => true,
                'redirect_url' => route('shop.checkout.cart.index'),
            ]);
        }

        Cart::collectTotals();

        try {
            $this->validateOrder();
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $cart = Cart::getCart();

        if (request()->hasFile('receipt')) {
            $receiptPath = request()->file('receipt')->store('offline_payments/receipts', 'public');
            session(['checkout_receipt_path' => $receiptPath]);
        }

        if ($selectedOfflineId = request('selected_offline_account_id') ?? request('selected_offline_destination_id')) {
            session(['checkout_selected_offline_account_id' => $selectedOfflineId]);
        }

        if ($redirectUrl = Payment::getRedirectUrl($cart)) {
            return new JsonResource([
                'redirect' => true,
                'redirect_url' => $redirectUrl,
            ]);
        }

        $data = (new OrderResource($cart))->jsonSerialize();

        try {
            $order = $this->orderRepository->create($data);
        } catch (CouponUsageLimitExceededException $e) {
            cart()->removeCouponCode();

            Cart::collectTotals();

            return new JsonResource([
                'redirect' => false,
                'message' => trans('shop::app.checkout.coupon.usage-limit-exceeded'),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        Cart::deActivateCart();

        session()->flash('order_id', $order->id);

        return new JsonResource([
            'redirect' => true,
            'redirect_url' => route('shop.checkout.onepage.success'),
        ]);
    }

    /**
     * Validate order before creation.
     *
     * @return void|\Exception
     */
    public function validateOrder()
    {
        $cart = Cart::getCart();

        $minimumOrderAmount = core()->getConfigData('sales.order_settings.minimum_order.minimum_order_amount') ?: 0;

        if (
            auth()->guard('customer')->check()
            && auth()->guard('customer')->user()->is_suspended
        ) {
            throw new \Exception(trans('shop::app.checkout.cart.suspended-account-message'));
        }

        if (
            auth()->guard('customer')->user()
            && ! auth()->guard('customer')->user()->status
        ) {
            throw new \Exception(trans('shop::app.checkout.cart.inactive-account-message'));
        }

        if (! Cart::haveMinimumOrderAmount()) {
            throw new \Exception(trans('shop::app.checkout.cart.minimum-order-message', ['amount' => core()->currency($minimumOrderAmount)]));
        }

        if ($cart->haveStockableItems() && ! $cart->shipping_address) {
            throw new \Exception(trans('shop::app.checkout.onepage.address.check-shipping-address'));
        }

        if (! $cart->billing_address) {
            throw new \Exception(trans('shop::app.checkout.onepage.address.check-billing-address'));
        }

        if (
            $cart->haveStockableItems()
            && ! $cart->selected_shipping_rate
        ) {
            throw new \Exception(trans('shop::app.checkout.cart.specify-shipping-method'));
        }

        if (! $cart->payment) {
            throw new \Exception(trans('shop::app.checkout.cart.specify-payment-method'));
        }

        // Point 3: Final server-side validation against bypasses
        $stateCode = (string) ($cart->shipping_address?->state ?? '');
        $shippingMethod = (string) ($cart->shipping_method ?? $cart->selected_shipping_rate?->method ?? '');
        $paymentMethod = (string) ($cart->payment?->method ?? '');

        if (! empty($stateCode) && ! $this->governorateDeliveryValidator->isDeliveryTypeEnabled($stateCode, $shippingMethod)) {
            throw new \Exception('طريقة التوصيل المحددة غير مفعلة في هذه المحافظة.');
        }

        if ($this->shippingMethodAdapter->isDeliveryPoint($shippingMethod)) {
            $additional = is_array($cart->shipping_address->additional)
                ? $cart->shipping_address->additional
                : json_decode($cart->shipping_address->additional ?? '[]', true);
            $deliveryPointId = isset($additional['delivery_point_id']) ? (int) $additional['delivery_point_id'] : null;

            if (! $deliveryPointId) {
                throw new \Exception('نقطة الاستلام مطلوبة لطريقة التوصيل المحددة.');
            }

            $this->governorateDeliveryValidator->validateDeliveryPoint($stateCode, $deliveryPointId);
        }

        if (! $this->paymentEligibilityChecker->isCartEligible($paymentMethod, $cart)) {
            $canonicalType = $this->shippingMethodAdapter->canonicalize($shippingMethod);
            if (strtolower(trim($paymentMethod)) === 'cashondelivery') {
                $errorMsg = ($canonicalType === ShippingMethodAdapter::CANONICAL_DELIVERY_POINT)
                    ? 'الدفع عند الاستلام غير متاح عند الاستلام من نقاط التوصيل.'
                    : 'الدفع عند الاستلام غير متاح في المحافظة المحددة.';
            } else {
                $errorMsg = 'طريقة الدفع المحددة غير متاحة للمحافظة أو طريقة التوصيل المختارة.';
            }

            throw new \Exception($errorMsg);
        }

        if (in_array(strtolower(trim($paymentMethod)), ['offline_payments', 'moneytransfer'], true)) {
            $hasUploadedReceipt = request()->hasFile('receipt');
            $hasSessionReceipt = ! empty(session('checkout_receipt_path')) || ! empty(request('receipt_path'));

            if (! $hasUploadedReceipt && ! $hasSessionReceipt) {
                throw new \Exception('يجب إرفاق صورة إشعار / وصل التحويل المالي لإتمام الطلب.');
            }

            if ($hasUploadedReceipt) {
                request()->validate([
                    'receipt' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
                ], [
                    'receipt.file' => 'يجب أن يكون مرفق التحويل ملفاً صالحاً.',
                    'receipt.mimes' => 'صيغة مرفق التحويل غير مدعومة (المسموح: jpg, jpeg, png, webp, pdf).',
                    'receipt.max' => 'حجم مرفق التحويل يجب ألا يتجاوز 5 ميجابايت.',
                ]);
            }
        }

        $this->validateAliExpressDeliverability($cart);
    }

    /**
     * Early cached check at checkout to prevent customers from paying for
     * AliExpress items/quantities rejected with DELIVERY_NOT_AVAILABLE_TO_YOUR_ADDRESS (505).
     */
    protected function validateAliExpressDeliverability($cart): void
    {
        if (! $cart || $cart->items->isEmpty()) {
            return;
        }

        if (! class_exists(AliExpressFreightService::class) || ! class_exists(AliExpressProductImport::class)) {
            return;
        }

        $freight = app(AliExpressFreightService::class);

        foreach ($cart->items as $item) {
            if ($item->parent_id !== null) {
                continue;
            }

            $import = AliExpressProductImport::where('product_id', $item->product_id)
                ->where('status', 'success')
                ->first();

            if (! $import || empty($import->aliexpress_product_id)) {
                continue;
            }

            $skuId = null;
            $variantId = data_get($item->additional, 'selected_configurable_option');
            if ($variantId && class_exists(ExternalVariantProjection::class)) {
                $skuId = ExternalVariantProjection::where('variant_product_id', (int) $variantId)
                    ->where('provider', 'aliexpress')
                    ->value('external_sku_id');
            }

            if (! $skuId) {
                $skuId = data_get($import->payload_snapshot, 'variants.0.sku_id');
            }

            $check = $freight->checkDeliverability(
                (string) $import->aliexpress_product_id,
                $skuId ? (string) $skuId : null,
                (int) $item->quantity
            );

            if (! ($check['deliverable'] ?? true)) {
                throw new \Exception(
                    "عذراً، المنتج ({$item->name}) غير قابل للشحن بالكمية المطلوبة ({$item->quantity}). يرجى تقليل الكمية أو إزالة المنتج ثم إعادة المحاولة."
                );
            }
        }
    }
}
