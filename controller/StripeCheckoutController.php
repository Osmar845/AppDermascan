<?php
require_once __DIR__ . '/../vendor/autoload.php';
use Stripe\Stripe;
use Stripe\Checkout\Session;

class StripeCheckoutController
{
    public function crearCheckout()
    {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));

        if (!$data || empty($data->id_plan)) {
            Response::error("ID del plan es requerido");
            return;
        }

        // Obtener plan
        global $pdo;
        $stm = $pdo->prepare("SELECT * FROM planes WHERE id_plan = :id AND activo = TRUE");
        $stm->execute(['id' => $data->id_plan]);
        $plan = $stm->fetch(PDO::FETCH_ASSOC);

        if (!$plan) {
            Response::error("Plan no encontrado");
            return;
        }

        Stripe::setApiKey($_ENV['STRIPE_SECRET_KEY']);

        // Crear Checkout Session
        $session = Session::create([
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'line_items' => [[
                'price_data' => [
                    'currency' => 'mxn',
                    'product_data' => [
                        'name' => "Plan {$plan['nombre']} - Dermascan",
                    ],
                    'unit_amount' => intval($plan['precio'] * 100),
                ],
                'quantity' => 1,
            ]],
            'metadata' => [
                'user_id' => $userId,
                'plan_id' => $plan['id_plan'],
                'plan_nombre' => $plan['nombre']
            ],
            'success_url' => $_ENV['FRONTEND_RETURN_URL'] . "?status=success",
            'cancel_url' => $_ENV['FRONTEND_RETURN_URL'] . "?status=cancel",
        ]);

        // Registrar transacción pendiente
        $stm2 = $pdo->prepare("
            INSERT INTO transacciones (id_usuario, id_plan, payment_intent_id, monto, estado)
            VALUES (:u, :plan, :pi, :monto, 'pendiente')
        ");
        $stm2->execute([
            'u' => $userId,
            'plan' => $plan['id_plan'],
            'pi' => $session->payment_intent,
            'monto' => $plan['precio']
        ]);

        Response::success("Checkout creado", [
            "url" => $session->url,
            "session_id" => $session->id
        ]);
    }
}
?>