<?php
// controller/CreditController.php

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
                    'creditos_disponibles' => (float)$suscripcionActiva['creditos_restantes'],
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
     * Verificar si tiene créditos suficientes para un servicio
     */
    public function verificarCreditos() {
        $userId = Auth::getUserId();
        
        try {
            $data = json_decode(file_get_contents("php://input"), true);
            $tipoServicio = $data['tipo_servicio'] ?? 'analisis_facial';
            
            // Obtener costo del servicio
            $queryCosto = "SELECT costo_creditos 
                          FROM costos_servicios 
                          WHERE tipo_servicio = :tipo AND activo = TRUE";
            
            $stmtCosto = $this->conn->prepare($queryCosto);
            $stmtCosto->bindParam(':tipo', $tipoServicio);
            $stmtCosto->execute();
            $costo = $stmtCosto->fetch(PDO::FETCH_ASSOC);
            
            if (!$costo) {
                Response::error("Servicio no encontrado");
                return;
            }
            
            // Obtener créditos disponibles
            $subscription = new Subscription($this->conn);
            $subscription->id_usuario = $userId;
            $suscripcion = $subscription->getActive();
            
            if (!$suscripcion) {
                Response::error("No tienes una suscripción activa", null, 403);
                return;
            }
            
            $creditosDisponibles = (float)$suscripcion['creditos_restantes'];
            $creditosRequeridos = (float)$costo['costo_creditos'];
            
            $tieneSuficientes = $creditosDisponibles >= $creditosRequeridos;
            
            Response::success("Verificación completada", [
                'tiene_suficientes' => $tieneSuficientes,
                'creditos_disponibles' => $creditosDisponibles,
                'creditos_requeridos' => $creditosRequeridos,
                'tipo_servicio' => $tipoServicio
            ]);
            
        } catch (Exception $e) {
            error_log("❌ Error verificando créditos: " . $e->getMessage());
            Response::serverError("Error al verificar créditos");
        }
    }

    /**
     * Consumir créditos por servicio específico
     */
    public function consumirCreditos() {
        $userId = Auth::getUserId();
        
        try {
            $data = json_decode(file_get_contents("php://input"), true);
            $tipoServicio = $data['tipo_servicio'] ?? 'analisis_facial';
            $descripcion = $data['descripcion'] ?? '';
            
            // Obtener costo del servicio
            $queryCosto = "SELECT costo_creditos, descripcion 
                          FROM costos_servicios 
                          WHERE tipo_servicio = :tipo AND activo = TRUE";
            
            $stmtCosto = $this->conn->prepare($queryCosto);
            $stmtCosto->bindParam(':tipo', $tipoServicio);
            $stmtCosto->execute();
            $costo = $stmtCosto->fetch(PDO::FETCH_ASSOC);
            
            if (!$costo) {
                Response::error("Servicio no encontrado");
                return;
            }
            
            $creditosAConsumir = (float)$costo['costo_creditos'];
            
            // Obtener suscripción activa
            $subscription = new Subscription($this->conn);
            $subscription->id_usuario = $userId;
            $suscripcion = $subscription->getActive();
            
            if (!$suscripcion) {
                Response::error("No tienes una suscripción activa", null, 403);
                return;
            }
            
            $creditosActuales = (float)$suscripcion['creditos_restantes'];
            
            // Verificar créditos suficientes
            if ($creditosActuales < $creditosAConsumir) {
                Response::error("Créditos insuficientes", [
                    'creditos_disponibles' => $creditosActuales,
                    'creditos_requeridos' => $creditosAConsumir
                ], 403);
                return;
            }
            
            // Descontar créditos
            $nuevosCreditos = $creditosActuales - $creditosAConsumir;
            
            $queryUpdate = "UPDATE suscripciones 
                           SET creditos_restantes = :nuevos 
                           WHERE id_suscripcion = :id";
            
            $stmtUpdate = $this->conn->prepare($queryUpdate);
            $stmtUpdate->bindParam(':nuevos', $nuevosCreditos);
            $stmtUpdate->bindParam(':id', $suscripcion['id_suscripcion']);
            $stmtUpdate->execute();
            
            // Registrar en log de créditos
            $this->registrarLogCredito(
                $userId, 
                'uso', 
                -$creditosAConsumir,
                $descripcion ?: $costo['descripcion'],
                $tipoServicio
            );
            
            Response::success("Créditos consumidos exitosamente", [
                'creditos_consumidos' => $creditosAConsumir,
                'creditos_restantes' => $nuevosCreditos,
                'tipo_servicio' => $tipoServicio
            ]);
            
        } catch (Exception $e) {
            error_log("❌ Error consumiendo créditos: " . $e->getMessage());
            Response::serverError("Error al consumir créditos");
        }
    }

    /**
     * Obtener costos de todos los servicios
     */
    public function obtenerCostosServicios() {
        try {
            $query = "SELECT tipo_servicio, costo_creditos, descripcion 
                     FROM costos_servicios 
                     WHERE activo = TRUE
                     ORDER BY costo_creditos ASC";
            
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            $costos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            Response::success("Costos obtenidos", $costos);
            
        } catch (Exception $e) {
            error_log("❌ Error obteniendo costos: " . $e->getMessage());
            Response::serverError("Error al obtener costos");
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
                    AND precio > 0
                    ORDER BY precio ASC";
            
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            
            $planes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            error_log("✅ " . count($planes) . " planes obtenidos (sin gratuito)");
            
            Response::success('Planes disponibles', $planes);
            
        } catch (Exception $e) {
            error_log("❌ Error obteniendo planes: " . $e->getMessage());
            Response::serverError('Error obteniendo planes');
        }
    }
    
    /**
     *  CREAR CHECKOUT SESSION DE STRIPE
     */
    public function crearCheckoutSession() {
        try {
            $userId = Auth::getUserId();
            $data = json_decode(file_get_contents("php://input"));
            
            error_log("📄 Creando checkout para usuario: $userId");
            error_log("📦 Data recibida: " . json_encode($data));

            if (empty($data->id_plan)) {
                error_log("❌ ID del plan no proporcionado");
                Response::error("El ID del plan es requerido");
                return;
            }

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

            if ($plan['precio'] <= 0) {
                error_log("⚠️ Intento de comprar plan gratuito - Usuario: $userId, Plan: {$plan['nombre']}");
                Response::error("El plan gratuito no está disponible para compra", null, 403);
                return;
            }

            error_log("✅ Plan encontrado: " . $plan['nombre']);

            if (empty($_ENV["STRIPE_SECRET_KEY"])) {
                error_log("❌ STRIPE_SECRET_KEY no configurada");
                Response::serverError("Stripe no está configurado correctamente");
                return;
            }

            \Stripe\Stripe::setApiKey($_ENV["STRIPE_SECRET_KEY"]);
            error_log("✅ Stripe API Key configurada");

            $baseUrl = $_ENV["FRONTEND_RETURN_URL"] ?? "https://app-dermascan.v2technoconsulting.com/";
            
            if (substr($baseUrl, -1) !== '/') {
                $baseUrl .= '/';
            }

            error_log("🌐 Base URL: $baseUrl");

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
                        "unit_amount" => intval($plan["precio"] * 100),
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

            $insertQuery = "INSERT INTO transacciones 
                           (id_usuario, id_plan, payment_intent_id, monto, moneda, estado, metadata)
                           VALUES (:u, :p, :pi, :m, 'MXN', 'pendiente', :meta)";
            
            $stmt2 = $this->conn->prepare($insertQuery);
            $stmt2->bindParam(':u', $userId);
            $stmt2->bindParam(':p', $plan["id_plan"]);
            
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

            Response::success("Checkout creado exitosamente", [
                "url" => $session->url,
                "session_id" => $session->id
            ]);
            
        } catch (\Stripe\Exception\ApiErrorException $e) {
            error_log("❌ Error de Stripe API: " . $e->getMessage());
            error_log("❌ Código de error: " . $e->getError()->code);
            error_log("❌ Tipo de error: " . $e->getError()->type);
            
            Response::error("Error al procesar el pago: " . $e->getMessage());
            
        } catch (Exception $e) {
            error_log("❌ Error creando checkout: " . $e->getMessage());
            error_log("❌ Stack trace: " . $e->getTraceAsString());
            
            Response::serverError("No se pudo crear el checkout: " . $e->getMessage());
        }
    }

    /**
     * EBHOOK DE STRIPE
     */
    public function stripeWebhook() {
        error_log("📨 Webhook recibido de Stripe");
        
        $endpointSecret = $_ENV["STRIPE_WEBHOOK_SECRET"] ?? '';

        if (empty($endpointSecret)) {
            error_log("❌ STRIPE_WEBHOOK_SECRET no configurado");
            http_response_code(500);
            exit();
        }

        $payload = @file_get_contents('php://input');
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

        try {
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

                $stmt = $this->conn->prepare("SELECT * FROM planes WHERE id_plan = :p");
                $stmt->bindParam(':p', $planId);
                $stmt->execute();
                $plan = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$plan) {
                    error_log("❌ Plan no encontrado en webhook: $planId");
                    break;
                }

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

                $off = $this->conn->prepare("
                    UPDATE suscripciones 
                    SET activa = 0 
                    WHERE id_usuario = :u AND activa = 1
                ");
                $off->bindParam(':u', $userId);
                $off->execute();

                error_log("✅ Suscripción anterior desactivada");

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
                $paymentIntent = $event->data->object;
                $piId = $paymentIntent->id;
                
                error_log("❌ Pago fallido: $piId");
                error_log("   Razón: " . ($paymentIntent->last_payment_error->message ?? 'Desconocida'));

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
                $session = $event->data->object;
                $sessionId = $session->id;
                
                error_log("⏰ Sesión expirada: $sessionId");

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
     * ✅ MEJORADO: Registrar en log de créditos con tipo de servicio
     */
    private function registrarLogCredito($userId, $tipo, $cantidad, $descripcion = '', $tipoServicio = '') {
        try {
            $query = "SELECT creditos_restantes FROM suscripciones 
                      WHERE id_usuario = :user_id AND activa = TRUE 
                      ORDER BY fecha_fin DESC LIMIT 1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $creditosActuales = $result ? (float)$result['creditos_restantes'] : 0;
            $creditosAnteriores = $creditosActuales - $cantidad;
            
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
            
            if (empty($descripcion)) {
                $descripcion = $tipo === 'uso' 
                    ? ($tipoServicio ? "Uso: $tipoServicio" : 'Análisis de piel realizado')
                    : ($tipo === 'recarga' ? 'Recarga de créditos' : 'Ajuste de créditos');
            }
            
            $logStmt->bindParam(':descripcion', $descripcion);
            $logStmt->execute();
            
        } catch (Exception $e) {
            error_log("Error registrando log de créditos: " . $e->getMessage());
        }
    }
}
?>