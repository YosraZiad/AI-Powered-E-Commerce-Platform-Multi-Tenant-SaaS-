<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Stripe\Exception\SignatureVerificationException;
use Stripe\PaymentIntent;
use Stripe\Stripe;
use Stripe\Webhook;

class PaymentController extends Controller
{
    public function createIntent(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'amount' => ['nullable', 'numeric', 'min:0.5'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $currency = strtolower((string) ($data['currency'] ?? 'usd'));
        $orderId = isset($data['order_id']) ? (int) $data['order_id'] : null;

        $order = null;
        if ($orderId) {
            $order = Order::query()->find($orderId);
            if (! $order || ($user->role !== 'admin' && $order->user_id !== $user->id)) {
                return response()->json(['message' => 'Order not found.'], 404);
            }
        }

        $amount = $order ? (float) $order->total : (float) ($data['amount'] ?? 0);
        if ($amount <= 0) {
            return response()->json([
                'message' => 'Amount is required when order_id is not provided.',
            ], 422);
        }

        $secretKey = (string) config('services.stripe.secret');
        if ($secretKey === '') {
            return response()->json([
                'message' => 'Stripe key not configured. Returning simulated payment intent.',
                'data' => [
                    'mode' => 'mock',
                    'payment_intent_id' => 'pi_mock_'.uniqid(),
                    'client_secret' => 'pi_mock_secret_'.uniqid(),
                    'amount' => round($amount, 2),
                    'currency' => $currency,
                    'order_id' => $order?->id,
                ],
            ]);
        }

        Stripe::setApiKey($secretKey);

        $intent = PaymentIntent::create([
            'amount' => (int) round($amount * 100),
            'currency' => $currency,
            'automatic_payment_methods' => ['enabled' => true],
            'metadata' => [
                'tenant_id' => (string) $tenant->id,
                'tenant_subdomain' => (string) $tenant->subdomain,
                'order_id' => (string) ($order?->id ?? ''),
                'user_id' => (string) $user->id,
            ],
        ]);

        return response()->json([
            'message' => 'Payment intent created successfully.',
            'data' => [
                'mode' => 'live',
                'payment_intent_id' => $intent->id,
                'client_secret' => $intent->client_secret,
                'amount' => round($amount, 2),
                'currency' => $currency,
                'order_id' => $order?->id,
            ],
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'payment_intent_id' => ['required', 'string', 'max:255'],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $intentId = (string) $data['payment_intent_id'];
        $orderId = isset($data['order_id']) ? (int) $data['order_id'] : null;

        $order = null;
        if ($orderId) {
            $order = Order::query()->find($orderId);
            if (! $order || ($user->role !== 'admin' && $order->user_id !== $user->id)) {
                return response()->json(['message' => 'Order not found.'], 404);
            }
        }

        $secretKey = (string) config('services.stripe.secret');
        if ($secretKey === '') {
            if ($order) {
                $order->update([
                    'payment_status' => 'paid',
                    'status' => $order->status === 'pending' ? 'processing' : $order->status,
                ]);
            }

            return response()->json([
                'message' => 'Payment confirmed in mock mode.',
                'data' => [
                    'mode' => 'mock',
                    'payment_intent_id' => $intentId,
                    'status' => 'succeeded',
                    'order_id' => $order?->id,
                ],
            ]);
        }

        Stripe::setApiKey($secretKey);
        $intent = PaymentIntent::retrieve($intentId);

        if ($intent->status === 'requires_confirmation') {
            $intent = $intent->confirm();
        }

        if ($intent->status === 'succeeded' && $order) {
            $order->update([
                'payment_status' => 'paid',
                'status' => $order->status === 'pending' ? 'processing' : $order->status,
            ]);
        }

        return response()->json([
            'message' => 'Payment confirmation processed.',
            'data' => [
                'mode' => 'live',
                'payment_intent_id' => $intent->id,
                'status' => $intent->status,
                'order_id' => $order?->id,
            ],
        ]);
    }

    public function webhook(Request $request)
    {
        $payload = $request->getContent();
        $signature = (string) $request->header('Stripe-Signature', '');
        $secret = (string) config('services.stripe.webhook_secret');

        try {
            if ($secret !== '') {
                $event = Webhook::constructEvent($payload, $signature, $secret);
            } else {
                $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
            }
        } catch (SignatureVerificationException $exception) {
            return response()->json(['message' => 'Invalid signature.'], 400);
        } catch (\Throwable $exception) {
            Log::warning('Stripe webhook parsing failed', ['error' => $exception->getMessage()]);
            return response()->json(['message' => 'Invalid payload.'], 400);
        }

        $type = is_array($event) ? ($event['type'] ?? null) : ($event->type ?? null);
        $object = is_array($event) ? ($event['data']['object'] ?? []) : ($event->data->object ?? null);

        if ($type === 'payment_intent.succeeded') {
            $orderId = (int) ((is_array($object) ? ($object['metadata']['order_id'] ?? 0) : ($object->metadata->order_id ?? 0)) ?: 0);

            if ($orderId > 0) {
                $order = Order::query()->find($orderId);
                if ($order) {
                    $order->update([
                        'payment_status' => 'paid',
                        'status' => $order->status === 'pending' ? 'processing' : $order->status,
                    ]);
                }
            }
        }

        return response()->json(['received' => true]);
    }
}
