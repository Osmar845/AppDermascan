<?php
// models/Subscription.php

class Subscription {
    
    private $conn;
    private $table_name = "suscripciones";
    
    // Propiedades
    public $id_suscripcion;
    public $id_usuario;
    public $id_plan;
    public $fecha_inicio;
    public $fecha_fin;
    public $creditos_restantes;
    public $activa;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    /**
     * Crear nueva suscripción
     */
    public function create() {
        $query = "INSERT INTO " . $this->table_name . "
                  SET id_usuario = :user_id,
                      id_plan = :plan_id,
                      fecha_inicio = :fecha_inicio,
                      fecha_fin = :fecha_fin,
                      creditos_restantes = :creditos,
                      activa = TRUE";
        
        $stmt = $this->conn->prepare($query);
        
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->bindParam(":plan_id", $this->id_plan);
        $stmt->bindParam(":fecha_inicio", $this->fecha_inicio);
        $stmt->bindParam(":fecha_fin", $this->fecha_fin);
        $stmt->bindParam(":creditos", $this->creditos_restantes);
        
        if ($stmt->execute()) {
            $this->id_suscripcion = $this->conn->lastInsertId();
            return true;
        }
        
        return false;
    }
    
    /**
     * Obtener suscripción activa del usuario
     */
    public function getActive() {
        $query = "SELECT s.*, p.nombre as plan_nombre, p.creditos_mensuales
                  FROM " . $this->table_name . " s
                  INNER JOIN planes p ON s.id_plan = p.id_plan
                  WHERE s.id_usuario = :user_id 
                  AND s.activa = TRUE
                  AND s.fecha_fin >= NOW()
                  ORDER BY s.fecha_fin DESC
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($row) {
            $this->id_suscripcion = $row['id_suscripcion'];
            $this->id_plan = $row['id_plan'];
            $this->fecha_inicio = $row['fecha_inicio'];
            $this->fecha_fin = $row['fecha_fin'];
            $this->creditos_restantes = $row['creditos_restantes'];
            $this->activa = $row['activa'];
            return $row;
        }
        
        return null;
    }
    
    /**
     * Obtener créditos disponibles
     */
    public function getCreditsAvailable() {
        $subscription = $this->getActive();
        
        if ($subscription) {
            // -1 significa ilimitado (plan premium)
            return $subscription['creditos_restantes'];
        }
        
        return 0;
    }
    
    /**
     * Descontar crédito
     */
    public function decrementCredit() {
        $query = "UPDATE " . $this->table_name . "
                  SET creditos_restantes = creditos_restantes - 1
                  WHERE id_usuario = :user_id 
                  AND activa = TRUE
                  AND creditos_restantes > 0
                  AND fecha_fin >= NOW()
                  ORDER BY fecha_fin DESC
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        
        return $stmt->execute() && $stmt->rowCount() > 0;
    }
    
    /**
     * Agregar créditos (recarga)
     */
    public function addCredits($cantidad) {
        $query = "UPDATE " . $this->table_name . "
                  SET creditos_restantes = creditos_restantes + :cantidad
                  WHERE id_suscripcion = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":cantidad", $cantidad);
        $stmt->bindParam(":id", $this->id_suscripcion);
        
        return $stmt->execute();
    }
    
    /**
     * Renovar suscripción
     */
    public function renew($nuevaFechaFin, $creditos) {
        $query = "UPDATE " . $this->table_name . "
                  SET fecha_fin = :fecha_fin,
                      creditos_restantes = :creditos
                  WHERE id_suscripcion = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":fecha_fin", $nuevaFechaFin);
        $stmt->bindParam(":creditos", $creditos);
        $stmt->bindParam(":id", $this->id_suscripcion);
        
        return $stmt->execute();
    }
    
    /**
     * Cancelar suscripción
     */
    public function cancel() {
        $query = "UPDATE " . $this->table_name . "
                  SET activa = FALSE
                  WHERE id_suscripcion = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_suscripcion);
        
        return $stmt->execute();
    }
    
    /**
     * Obtener historial de suscripciones del usuario
     */
    public function getHistory() {
        $query = "SELECT s.*, p.nombre as plan_nombre
                  FROM " . $this->table_name . " s
                  INNER JOIN planes p ON s.id_plan = p.id_plan
                  WHERE s.id_usuario = :user_id
                  ORDER BY s.fecha_inicio DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Verificar si tiene créditos disponibles
     */
    public function hasCredits() {
        $creditos = $this->getCreditsAvailable();
        
        // -1 = ilimitado, >0 = tiene créditos
        return ($creditos == -1 || $creditos > 0);
    }
    
    /**
     * Crear suscripción gratuita por defecto
     */
    public function createFreePlan() {
        // Obtener ID del plan gratuito
        $planQuery = "SELECT id_plan, creditos_mensuales, duracion_dias 
                     FROM planes 
                     WHERE nombre = 'Gratuito' 
                     LIMIT 1";
        $planStmt = $this->conn->prepare($planQuery);
        $planStmt->execute();
        $plan = $planStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$plan) {
            return false;
        }
        
        $this->id_plan = $plan['id_plan'];
        $this->creditos_restantes = $plan['creditos_mensuales'];
        $this->fecha_inicio = date('Y-m-d H:i:s');
        $this->fecha_fin = date('Y-m-d H:i:s', strtotime('+' . $plan['duracion_dias'] . ' days'));
        
        return $this->create();
    }
    
    /**
     * Verificar suscripciones expiradas y desactivarlas
     */
    public static function checkExpiredSubscriptions($db) {
        $query = "UPDATE suscripciones 
                  SET activa = FALSE 
                  WHERE fecha_fin < NOW() AND activa = TRUE";
        
        $stmt = $db->prepare($query);
        return $stmt->execute();
    }
}
?>