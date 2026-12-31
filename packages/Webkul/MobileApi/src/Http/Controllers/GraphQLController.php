<?php

namespace Webkul\MobileApi\Http\Controllers;

use App\Http\Controllers\Controller;
use GraphQL\Error\DebugFlag;
use GraphQL\Error\Error;
use GraphQL\GraphQL;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Customer\Models\Customer;
use Webkul\MobileApi\GraphQL\Context;
use Webkul\MobileApi\GraphQL\Schema;

class GraphQLController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $query = $request->input('query');
        $variables = $request->input('variables');

        if (! $query && $request->getContent()) {
            $content = json_decode($request->getContent(), true);
            if (is_array($content)) {
                $query = $content['query'] ?? null;
                $variables = $content['variables'] ?? $variables;
            } else {
                $query = $request->getContent();
            }
        }

        if (is_string($variables)) {
            $variables = json_decode($variables, true);
        }

        if (! $query) {
            return response()->json([
                'errors' => [
                    ['message' => 'GraphQL query is required.'],
                ],
            ], 400);
        }

        // Customer authentication via Sanctum, bearer token, or session
        $customer = null;
        try {
            $bearerToken = $request->bearerToken();
            if ($bearerToken) {
                if (class_exists(PersonalAccessToken::class)) {
                    $tokenModel = PersonalAccessToken::findToken($bearerToken);
                    if ($tokenModel && $tokenModel->tokenable) {
                        $customer = $tokenModel->tokenable;
                    }
                }
                if (! $customer && class_exists(Customer::class)) {
                    $customer = Customer::where('api_token', $bearerToken)->first();
                }
            }

            if (! $customer && auth()->guard('sanctum')->check()) {
                $customer = auth()->guard('sanctum')->user();
            } elseif (! $customer && auth()->guard('customer')->check()) {
                $customer = auth()->guard('customer')->user();
            }

            if ($customer && auth()->guard('customer')) {
                auth()->guard('customer')->setUser($customer);
                Cart::initCart($customer);
            }
        } catch (\Throwable $e) {
            $customer = null;
        }

        // Restore guest cart if token provided safely
        if (! $customer) {
            $cachedCartId = $bearerToken ? Cache::get("mobile_guest_cart_{$bearerToken}") : null;
            $cartId = $request->header('X-CART-ID') ?? $request->header('X-Cart-Id');

            $allowedCartId = null;
            if ($cachedCartId) {
                if (! $cartId || (int) $cartId === (int) $cachedCartId) {
                    $allowedCartId = $cachedCartId;
                }
            } elseif (Cart::getCart()) {
                $sessionCartId = Cart::getCart()->id;
                if (! $cartId || (int) $cartId === (int) $sessionCartId) {
                    $allowedCartId = $sessionCartId;
                }
            }

            if ($allowedCartId) {
                $existingCart = app(CartRepository::class)->find($allowedCartId);
                if ($existingCart && $existingCart->is_active && (bool) $existingCart->is_guest) {
                    Cart::setCart($existingCart);
                }
            }
        }

        $context = new Context(
            request: $request,
            customer: $customer
        );

        $schema = (new Schema)->build();

        $result = GraphQL::executeQuery(
            schema: $schema,
            source: $query,
            rootValue: null,
            contextValue: $context,
            variableValues: $variables
        );

        // Persist guest cart to cache for subsequent calls
        $activeCart = Cart::getCart();
        if ($activeCart && ! $customer && $bearerToken) {
            Cache::put("mobile_guest_cart_{$bearerToken}", $activeCart->id, now()->addDays(30));
        }

        if (! empty($result->errors)) {
            $safeVariables = $this->redactSensitiveVariables($variables);

            foreach ($result->errors as $error) {
                Log::error('[MobileApi GraphQL Error] '.$error->getMessage(), [
                    'previous' => $error->getPrevious()?->getMessage(),
                    'trace' => config('app.debug') ? $error->getPrevious()?->getTraceAsString() : null,
                    'variables' => $safeVariables,
                ]);
            }
        }

        $result->setErrorFormatter(function (Error $error) {
            $prev = $error->getPrevious();
            if (config('app.debug')) {
                $msg = $prev ? $prev->getMessage() : $error->getMessage();
            } else {
                $msg = $prev ? 'حدث خطأ أثناء معالجة الطلب. يرجى المحاولة لاحقاً.' : $error->getMessage();
            }

            return [
                'message' => $msg,
                'locations' => $error->getLocations(),
                'path' => $error->getPath(),
            ];
        });

        $debug = config('app.debug')
            ? (DebugFlag::INCLUDE_DEBUG_MESSAGE | DebugFlag::INCLUDE_TRACE)
            : DebugFlag::NONE;

        return response()->json($result->toArray($debug));
    }

    /**
     * Redact sensitive keys recursively before logging GraphQL variables.
     */
    protected function redactSensitiveVariables(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $sensitiveKeys = [
            'password',
            'password_confirmation',
            'current_password',
            'new_password',
            'token',
            'api_token',
            'access_token',
            'refresh_token',
            'otp',
            'secret',
            'card_number',
            'cvv',
        ];

        $redacted = [];
        foreach ($value as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), $sensitiveKeys, true)) {
                $redacted[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $redacted[$k] = $this->redactSensitiveVariables($v);
            } else {
                $redacted[$k] = $v;
            }
        }

        return $redacted;
    }
}
