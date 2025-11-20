<?php
// controllers/CreditController.php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../model/Subscription.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../vendor/autoload.php';

class CreditController {
    
    private $conn;
    
    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
    }
    
    /**
     * Obtener créditos disponibles
     */
    public function obtenerCreditos() {
        $userId = Auth::getUserId();
        
        try {
            $subscription = new Subscription($this->conn);
            $subscription->id_usuario = $userId;
            
            $suscripcionActiva = $subscription->getActive();
            
            if ($suscripcionActiva) {
                $data = [
                    'creditos_disponibles' => (int)$suscripcionActiva['creditos_restantes'],
                    'plan_actual' => $suscripcionActiva['plan_nombre'],
                    'fecha_vencimiento' => $suscripcionActiva['fecha_fin'],
                    'es_ilimitado' => $suscripcionActiva['creditos_restantes'] == -1
                ];
                
                Response::success('Créditos obtenidos', $data);
            } else {
                Response::error('No tienes una suscripción activa', null, 402);
            }
            
        } catch (Exception $e) {
            error_log("Error obteniendo créditos: " . $e->getMessage());
            Response::serverError('Error obteniendo créditos');
        }
    }
   
    /**
     * Obtener historial de transacciones
     */
    public function obtenerHistorialTransacciones() {
        $userId = Auth::getUserId();
        
        try {
            $query = "SELECT t.*, p.nombre as plan_nombre 
                      FROM transacciones t
                      INNER JOIN planes p ON t.id_plan = p.id_plan
                      WHERE t.id_usuario = :user_id 
                      ORDER BY t.fecha_creacion DESC 
                      LIMIT 50";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            
            $transacciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            Response::success('Historial obtenido', $transacciones);
            
        } catch (Exception $e) {
            error_log("Error obteniendo historial: " . $e->getMessage());
            Response::serverError('Error obteniendo historial');
        }
    }
    
    /**
     * Obtener historial de uso de créditos
     */
    public function obtenerHistorial() {
        $userId = Auth::getUserId();
        
        try {
            $query = "SELECT * FROM log_creditos 
                      WHERE id_usuario = :user_id 
                      ORDER BY fecha DESC 
                      LIMIT 50";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            
            $historial = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            Response::success('Historial obtenido', $historial);
            
        } catch (Exception $e) {
            Response::serverError('Error obteniendo historial');
        }
    }
    
    /**
     * Obtener planes disponibles
     */
    public function obtenerPlanes() {
        try {
            $query = "SELECT id_plan, nombre, descripcion, creditos_mensuales, 
                             precio, duracion_dias 
                      FROM planes 
                      WHERE activo = TRUE 
                      ORDER BY precio ASC";
            
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            
            $planes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            Response::success('Planes disponibles', $planes);
            
        } catch (Exception $e) {
            Response::serverError('Error obteniendo planes');
        }
    }
    
    /**
     * 🔥 CREAR CHECKOUT SESSION DE STRIPE
     */
    public function crearCheckoutSession() {
        try {
            // ✅ 1. AUTENTICAR USUARIO
            $userId = Auth::getUserId();
            
            // ✅ 2. OBTENER DATOS DEL REQUEST
            $data = json_decode(file_get_contents("php://input"));
            
            error_log("🔄 Creando checkout para usuario: $userId");
            error_log("📦 Data recibida: " . json_encode($data));

            // ✅ 3. VALIDAR ID DEL PLAN
            if (empty($data->id_plan)) {
                error_log("❌ ID del plan no proporcionado");
                Response::error("El ID del plan es requerido");
                return;
            }

            // ✅ 4. OBTENER INFORMACIÓN DEL PLAN
            $query = "SELECT * FROM planes WHERE id_plan = :id AND activo = TRUE";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $data->id_plan);
            $stmt->execute();
            $plan = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$plan) {
                error_log("❌ Plan no encontrado: " . $data->id_plan);
                Response::notFound("Plan no encontrado");
                return;
            }

            error_log("✅ Plan encontrado: " . $plan['nombre']);

            // ✅ 5. VERIFICAR CONFIGURACIÓN DE STRIPE
            if (empty($_ENV["STRIPE_SECRET_KEY"])) {
                error_log("❌ STRIPE_SECRET_KEY no configurada");
                Response::serverError("Stripe no está configurado correctamente");
                return;
            }

            // ✅ 6. CONFIGURAR STRIPE
            \Stripe\Stripe::setApiKey($_ENV["STRIPE_SECRET_KEY"]);
            error_log("✅ Stripe API Key configurada");

            // ✅ 7. OBTENER URL BASE PARA SUCCESS/CANCEL
            $baseUrl = $_ENV["FRONTEND_RETURN_URL"] ?? "https://app-dermascan.v2technoconsulting.com/";
            
            // Asegurarse de que termine con /
            if (substr($baseUrl, -1) !== '/') {
                $baseUrl .= '/';
            }

            error_log("🌐 Base URL: $baseUrl");

            // ✅ 8. CREAR SESIÓN DE CHECKOUT
            $session = \Stripe\Checkout\Session::create([
                "payment_method_types" => ["card"],
                "mode" => "payment",
                "line_items" => [[
                    "price_data" => [
                        "currency" => "mxn",
                        "product_data" => [
                            "name" => "Plan " . $plan["nombre"] . " - Dermascan",
                            "description" => $plan["descripcion"],
                        ],
                        "unit_amount" => intval($plan["precio"] * 100), // Convertir a centavos
                    ],
                    "quantity" => 1,
                ]],
                "metadata" => [
                    "user_id" => $userId,
                    "plan_id" => $plan["id_plan"],
                    "plan_nombre" => $plan["nombre"],
                ],
                "success_url" => $baseUrl . "pago-exitoso?session_id={CHECKOUT_SESSION_ID}",
                "cancel_url" => $baseUrl . "pago-cancelado",
            ]);

            error_log("✅ Sesión de Stripe creada: " . $session->id);
            error_log("🔗 URL de checkout: " . $session->url);

            // ✅ 9. REGISTRAR TRANSACCIÓN PENDIENTE
            $insertQuery = "INSERT INTO transacciones 
                           (id_usuario, id_plan, payment_intent_id, monto, moneda, estado, metadata)
                           VALUES (:u, :p, :pi, :m, 'MXN', 'pendiente', :meta)";
            
            $stmt2 = $this->conn->prepare($insertQuery);
            $stmt2->bindParam(':u', $userId);
            $stmt2->bindParam(':p', $plan["id_plan"]);
            
            // El payment_intent puede ser null al crear la sesión
            $paymentIntentId = $session->payment_intent ?? $session->id;
            $stmt2->bindParam(':pi', $paymentIntentId);
            $stmt2->bindParam(':m', $plan["precio"]);
            
            $metadata = json_encode([
                'session_id' => $session->id,
                'plan_nombre' => $plan['nombre']
            ]);
            $stmt2->bindParam(':meta', $metadata);
            
            if (!$stmt2->execute()) {
                error_log("⚠️ Error guardando transacción: " . json_encode($stmt2->errorInfo()));
            } else {
                error_log("✅ Transacción registrada");
            }

            // ✅ 10. RESPONDER CON LA URL DE CHECKOUT
            Response::success("Checkout creado exitosamente", [
                "url" => $session->url,
                "session_id" => $session->id
            ]);
            
        } catch (\Stripe\Exception\ApiErrorException $e) {
            // Error específico de Stripe
            error_log("❌ Error de Stripe API: " . $e->getMessage());
            error_log("❌ Código de error: " . $e->getError()->code);
            error_log("❌ Tipo de error: " . $e->getError()->type);
            
            Response::error("Error al procesar el pago: " . $e->getMessage());
            
        } catch (Exception $e) {
            // Error general
            error_log("❌ Error creando checkout: " . $e->getMessage());
            error_log("❌ Stack trace: " . $e->getTraceAsString());
            
            Response::serverError("No se pudo crear el checkout: " . $e->getMessage());
        }
    }

    /**
     * 🔥 WEBHOOK DE STRIPE
     */
    public function stripeWebhook() {
        error_log("🔔 Webhook recibido de Stripe");
        
        $endpointSecret = $_ENV["STRIPE_WEBHOOK_SECRET"] ?? '';

        if (empty($endpointSecret)) {
            error_log("❌ STRIPE_WEBHOOK_SECRET no configurado");
            http_response_code(500);
            exit();
        }

        $payload = @file_get_contents('php://input');
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

        try {
            // ✅ VERIFICAR FIRMA DEL WEBHOOK
            $event = \Stripe\Webhook::constructEvent(
                $payload, 
                $sigHeader, 
                $endpointSecret
            );

            error_log("✅ Webhook verificado: " . $event->type);

        } catch (\UnexpectedValueException $e) {
            error_log("❌ Payload inválido: " . $e->getMessage());
            http_response_code(400);
            exit();
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            error_log("❌ Firma inválida: " . $e->getMessage());
            http_response_code(400);
            exit();
        }

        // ✅ PROCESAR EVENTO
        switch ($event->type) {
            case "checkout.session.completed":
                $session = $event->data->object;

                $userId = $session->metadata->user_id ?? null;
                $planId = $session->metadata->plan_id ?? null;
                $paymentIntent = $session->payment_intent;

                if (!$userId || !$planId) {
                    error_log("⚠️ Metadata incompleta en webhook");
                    break;
                }

                error_log("🎉 Pago completado - Usuario: $userId, Plan: $planId");

                // ✅ OBTENER PLAN
                $stmt = $this->conn->prepare("SELECT * FROM planes WHERE id_plan = :p");
                $stmt->bindParam(':p', $planId);
                $stmt->execute();
                $plan = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$plan) {
                    error_log("❌ Plan no encontrado en webhook: $planId");
                    break;
                }

                // ✅ 1. ACTUALIZAR TRANSACCIÓN A COMPLETADA
                $upd = $this->conn->prepare("
                    UPDATE transacciones 
                    SET estado = 'completada', fecha_completado = NOW()
                    WHERE payment_intent_id = :pi OR metadata LIKE :session
                ");
                $upd->bindParam(':pi', $paymentIntent);
                $sessionSearch = '%' . $session->id . '%';
                $upd->bindParam(':session', $sessionSearch);
                $upd->execute();

                error_log("✅ Transacción actualizada a completada");

                // ✅ 2. DESACTIVAR SUSCRIPCIÓN ACTIVA
                $off = $this->conn->prepare("
                    UPDATE suscripciones 
                    SET activa = 0 
                    WHERE id_usuario = :u AND activa = 1
                ");
                $off->bindParam(':u', $userId);
                $off->execute();

                error_log("✅ Suscripción anterior desactivada");

                // ✅ 3. CREAR NUEVA SUSCRIPCIÓN
                $inicio = date('Y-m-d H:i:s');
                $fin = date('Y-m-d H:i:s', strtotime("+" . $plan["duracion_dias"] . " days"));

                $ins = $this->conn->prepare("
                    INSERT INTO suscripciones 
                    (id_usuario, id_plan, fecha_inicio, fecha_fin, creditos_restantes, activa)
                    VALUES (:u, :p, :fi, :ff, :c, 1)
                ");
                $ins->bindParam(':u', $userId);
                $ins->bindParam(':p', $planId);
                $ins->bindParam(':fi', $inicio);
                $ins->bindParam(':ff', $fin);
                $ins->bindParam(':c', $plan["creditos_mensuales"]);
                $ins->execute();

                error_log("🎯 SUSCRIPCIÓN ACTIVADA - Usuario: $userId - Créditos: {$plan["creditos_mensuales"]}");

                break;

            case "payment_intent.payment_failed":
                // 💳 PAGO FALLIDO
                $paymentIntent = $event->data->object;
                $piId = $paymentIntent->id;
                
                error_log("❌ Pago fallido: $piId");
                error_log("   Razón: " . ($paymentIntent->last_payment_error->message ?? 'Desconocida'));

                // Actualizar transacción como fallida
                $fail = $this->conn->prepare("
                    UPDATE transacciones 
                    SET estado = 'fallida', 
                        metadata = JSON_SET(COALESCE(metadata, '{}'), '$.error', :error)
                    WHERE payment_intent_id = :pi
                ");
                $errorMsg = $paymentIntent->last_payment_error->message ?? 'Error desconocido';
                $fail->bindParam(':error', $errorMsg);
                $fail->bindParam(':pi', $piId);
                $fail->execute();

                error_log("✅ Transacción marcada como fallida");
                break;

            case "checkout.session.expired":
                // ⏰ SESIÓN EXPIRADA
                $session = $event->data->object;
                $sessionId = $session->id;
                
                error_log("⏰ Sesión expirada: $sessionId");

                // Marcar transacción como expirada
                $exp = $this->conn->prepare("
                    UPDATE transacciones 
                    SET estado = 'expirada'
                    WHERE metadata LIKE :session AND estado = 'pendiente'
                ");
                $sessionSearch = '%' . $sessionId . '%';
                $exp->bindParam(':session', $sessionSearch);
                $exp->execute();

                error_log("✅ Transacción marcada como expirada");
                break;

            case "payment_intent.succeeded":
                // ✅ Payment Intent exitoso (backup de checkout.session.completed)
                $paymentIntent = $event->data->object;
                error_log("✅ Payment Intent exitoso: " . $paymentIntent->id);
                error_log("   (Ya procesado en checkout.session.completed)");
                break;

            default:
                error_log("ℹ️ Evento no procesado: " . $event->type);
        }

        http_response_code(200);
    }

    /**
     * Cambiar plan (legacy - deprecado)
     */
    public function cambiarPlan() {
        Response::error('Usa el endpoint /creditos/crear-checkout para cambiar de plan', null, 410);
    }
    
    /**
     * Agregar créditos manualmente (admin)
     */
    public function agregarCreditos() {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        if (empty($data->cantidad) || $data->cantidad <= 0) {
            Response::error('Cantidad inválida');
        }
        
        try {
            $subscription = new Subscription($this->conn);
            $subscription->id_usuario = $userId;
            
            $suscripcionActiva = $subscription->getActive();
            
            if (!$suscripcionActiva) {
                Response::error('No tienes una suscripción activa');
            }
            
            $subscription->id_suscripcion = $suscripcionActiva['id_suscripcion'];
            
            if ($subscription->addCredits($data->cantidad)) {
                $this->registrarLogCredito($userId, 'recarga', $data->cantidad);
                
                Response::success('Créditos agregados exitosamente', [
                    'creditos_agregados' => $data->cantidad
                ]);
            } else {
                Response::serverError('Error agregando créditos');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error agregando créditos');
        }
    }
    
    /**
     * Registrar en log de créditos
     */
    private function registrarLogCredito($userId, $tipo, $cantidad) {
        try {
            $query = "SELECT creditos_restantes FROM suscripciones 
                      WHERE id_usuario = :user_id AND activa = TRUE 
                      ORDER BY fecha_fin DESC LIMIT 1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $creditosActuales = $result ? $result['creditos_restantes'] : 0;
            $creditosAnteriores = $tipo === 'compra' 
                ? $creditosActuales - $cantidad 
                : $creditosActuales + $cantidad;
            
            $logQuery = "INSERT INTO log_creditos 
                         (id_usuario, tipo_operacion, cantidad, creditos_antes, creditos_despues, descripcion)
                         VALUES 
                         (:user_id, :tipo, :cantidad, :antes, :despues, :descripcion)";
            
            $logStmt = $this->conn->prepare($logQuery);
            $logStmt->bindParam(':user_id', $userId);
            $logStmt->bindParam(':tipo', $tipo);
            $logStmt->bindParam(':cantidad', abs($cantidad));
            $logStmt->bindParam(':antes', $creditosAnteriores);
            $logStmt->bindParam(':despues', $creditosActuales);
            
            $descripcion = $tipo === 'compra' 
                ? 'Compra de créditos' 
                : ($tipo === 'uso' ? 'Análisis de piel realizado' : 'Ajuste de créditos');
            $logStmt->bindParam(':descripcion', $descripcion);
            
            $logStmt->execute();
            
        } catch (Exception $e) {
            error_log("Error registrando log de créditos: " . $e->getMessage());
        }
    }
}
?>