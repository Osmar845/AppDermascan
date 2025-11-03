<?php
// controllers/CreditController.php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../model/Subscription.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';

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
     * Cambiar plan (actualizar suscripción)
     */
    public function cambiarPlan() {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        if (empty($data->id_plan)) {
            Response::error('ID del plan es requerido');
        }
        
        try {
            // Obtener información del nuevo plan
            $planQuery = "SELECT * FROM planes WHERE id_plan = :id AND activo = TRUE";
            $planStmt = $this->conn->prepare($planQuery);
            $planStmt->bindParam(':id', $data->id_plan);
            $planStmt->execute();
            
            $plan = $planStmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$plan) {
                Response::notFound('Plan no encontrado');
            }
            
            $this->conn->beginTransaction();
            
            // Desactivar suscripción actual
            $deactivateQuery = "UPDATE suscripciones 
                               SET activa = FALSE 
                               WHERE id_usuario = :user_id AND activa = TRUE";
            $deactivateStmt = $this->conn->prepare($deactivateQuery);
            $deactivateStmt->bindParam(':user_id', $userId);
            $deactivateStmt->execute();
            
            // Crear nueva suscripción
            $subscription = new Subscription($this->conn);
            $subscription->id_usuario = $userId;
            $subscription->id_plan = $plan['id_plan'];
            $subscription->fecha_inicio = date('Y-m-d H:i:s');
            $subscription->fecha_fin = date('Y-m-d H:i:s', strtotime('+' . $plan['duracion_dias'] . ' days'));
            $subscription->creditos_restantes = $plan['creditos_mensuales'];
            
            if ($subscription->create()) {
                $this->conn->commit();
                
                Response::success('Plan actualizado exitosamente', [
                    'plan' => $plan['nombre'],
                    'creditos' => $plan['creditos_mensuales'],
                    'fecha_vencimiento' => $subscription->fecha_fin
                ]);
            } else {
                $this->conn->rollBack();
                Response::serverError('Error actualizando plan');
            }
            
        } catch (Exception $e) {
            $this->conn->rollBack();
            error_log("Error cambiando plan: " . $e->getMessage());
            Response::serverError('Error actualizando plan');
        }
    }
    
    /**
     * Agregar créditos manualmente (admin o compra)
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
                // Registrar en log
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
     * Método privado para registrar en log de créditos
     */
    private function registrarLogCredito($userId, $tipo, $cantidad) {
        try {
            // Obtener créditos actuales
            $query = "SELECT creditos_restantes FROM suscripciones 
                      WHERE id_usuario = :user_id AND activa = TRUE 
                      ORDER BY fecha_fin DESC LIMIT 1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $creditosActuales = $result ? $result['creditos_restantes'] : 0;
            $creditosAnteriores = $tipo === 'recarga' 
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
            
            $descripcion = $tipo === 'recarga' 
                ? 'Recarga de créditos' 
                : ($tipo === 'uso' ? 'Análisis de piel realizado' : 'Ajuste de créditos');
            $logStmt->bindParam(':descripcion', $descripcion);
            
            $logStmt->execute();
            
        } catch (Exception $e) {
            error_log("Error registrando log de créditos: " . $e->getMessage());
        }
    }
}
?>