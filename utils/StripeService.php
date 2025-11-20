<?php
// utils/StripeService.php

require_once __DIR__ . '/../vendor/autoload.php';

use Stripe\Stripe;
use Stripe\PaymentIntent;
use Stripe\Exception\ApiErrorException;

class StripeService {
    
    private $secretKey;
    
    public function __construct() {
        $this->secretKey = $_ENV['STRIPE_SECRET_KEY'] ?? '';
        
        if (empty($this->secretKey)) {
            error_log("⚠️ STRIPE_SECRET_KEY no está configurada");
            throw new Exception("Stripe no está configurado correctamente");
        }
        
        Stripe::setApiKey($this->secretKey);
    }

    /**
     * Crear Payment Intent
     */
    public function crearPaymentIntent($amount, $currency = 'mxn', $metadata = []) {
        try {
            $amountInCents = intval($amount * 100);

            $paymentIntent = PaymentIntent::create([
                'amount' => $amountInCents,
                'currency' => $currency,
                'metadata' => $metadata,
                'payment_method_types' => ['card'],
                'description' => 'Compra de créditos - Dermascan',
            ]);

            return [
                'success' => true,
                'client_secret' => $paymentIntent->client_secret,
                'payment_intent_id' => $paymentIntent->id,
                'amount' => $amount,
                'currency' => strtoupper($currency)
            ];

        } catch (ApiErrorException $e) {
            return [
                'success' => false,
                'message' => 'Error al procesar el pago: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Verificar estado del pago
     */
    public function verificarPago($paymentIntentId) {
        try {
            $paymentIntent = PaymentIntent::retrieve($paymentIntentId);

            return [
                'success' => true,
                'status' => $paymentIntent->status,
                'amount' => $paymentIntent->amount / 100,
                'currency' => $paymentIntent->currency,
                'paid' => $paymentIntent->status === 'succeeded'
            ];

        } catch (ApiErrorException $e) {
            return [
                'success' => false,
                'message' => 'Error al verificar el pago'
            ];
        }
    }

    /**
     * Cancelar pago
     */
    public function cancelarPago($paymentIntentId) {
        try {
            $paymentIntent = PaymentIntent::retrieve($paymentIntentId);
            $paymentIntent->cancel();

            return [
                'success' => true,
                'message' => 'Pago cancelado exitosamente'
            ];

        } catch (ApiErrorException $e) {
            return [
                'success' => false,
                'message' => 'Error al cancelar el pago'
            ];
        }
    }

    /**
     * Crear reembolso
     */
    public function crearReembolso($paymentIntentId, $amount = null) {
        try {
            $refundData = ['payment_intent' => $paymentIntentId];

            if ($amount !== null) {
                $refundData['amount'] = intval($amount * 100);
            }

            $refund = \Stripe\Refund::create($refundData);

            return [
                'success' => true,
                'refund_id' => $refund->id,
                'amount' => $refund->amount / 100,
                'status' => $refund->status
            ];

        } catch (ApiErrorException $e) {
            return [
                'success' => false,
                'message' => 'Error al crear el reembolso'
            ];
        }
    }
}
?>