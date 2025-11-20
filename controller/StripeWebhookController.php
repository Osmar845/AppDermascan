<?php
require_once __DIR__ . '/../vendor/autoload.php';

use Stripe\Stripe;
use Stripe\Webhook;

class StripeWebhookController
{
    public function handleWebhook()
    {
        $payload = @file_get_contents('php://input');
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
        $endpointSecret = $_ENV['STRIPE_WEBHOOK_SECRET'];

        try {
            $event = Webhook::constructEvent(
                $payload,
                $sigHeader,
                $endpointSecret
            );

            if ($event->type === 'checkout.session.completed') {
                $session = $event->data->object;

                $paymentIntent = $session->payment_intent;
                $userId = $session->metadata->user_id;
                $planId = $session->metadata->plan_id;

                global $pdo;

                // Marcar transacción completada
                $pdo->prepare("
                    UPDATE transacciones 
                    SET estado = 'completada', fecha_completado = NOW()
                    WHERE payment_intent_id = :pi
                ")->execute(['pi' => $paymentIntent]);

                // Obtener plan
                $stm = $pdo->prepare("SELECT * FROM planes WHERE id_plan = ?");
                $stm->execute([$planId]);
                $plan = $stm->fetch(PDO::FETCH_ASSOC);

                // Desactivar suscripción actual
                $pdo->prepare("UPDATE suscripciones SET activa = FALSE WHERE id_usuario = ? AND activa = TRUE")
                    ->execute([$userId]);

                // Crear nueva suscripción
                $pdo->prepare("
                    INSERT INTO suscripciones (id_usuario, id_plan, fecha_inicio, fecha_fin, creditos_restantes, activa)
                    VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? DAY), ?, TRUE)
                ")->execute([$userId, $planId, $plan['duracion_dias'], $plan['creditos_mensuales']]);
            }

            http_response_code(200);
        } catch (Exception $e) {
            error_log("❌ Error webhook: " . $e->getMessage());
            http_response_code(400);
        }
    }
}
?>