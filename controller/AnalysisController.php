<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';

class AnalysisController {
    
    private $conn;
    
    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
    }
    
    /**
     * Guardar nuevo análisis
     */
    public function guardar() {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        // Validar datos mínimos
        if (empty($data->tipo_piel)) {
            Response::error('Tipo de piel es requerido');
        }
        
        try {
            // Verificar créditos disponibles
            if (!$this->verificarCreditos($userId)) {
                Response::error('No tienes créditos disponibles', null, 402);
            }
            
            $this->conn->beginTransaction();
            
            // Guardar análisis
            $query = "INSERT INTO historial_analisis 
                      (id_usuario, tipo_piel, tono_piel, imperfecciones, manchas, acne, imagen_base64)
                      VALUES 
                      (:user_id, :tipo_piel, :tono_piel, :imperfecciones, :manchas, :acne, :imagen)";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':tipo_piel', $data->tipo_piel);
            $stmt->bindParam(':tono_piel', $data->tono_piel ?? 'No especificado');
            $stmt->bindParam(':imperfecciones', $data->imperfecciones ?? 'No especificado');
            $stmt->bindParam(':manchas', $data->manchas ?? 'No especificado');
            $stmt->bindParam(':acne', $data->acne ?? 'No especificado');
            $stmt->bindParam(':imagen', $data->imagen_base64);
            
            if (!$stmt->execute()) {
                $this->conn->rollBack();
                Response::serverError('Error guardando análisis');
            }
            
            $analisisId = $this->conn->lastInsertId();
            
            // Guardar productos recomendados si existen
            if (!empty($data->productos_recomendados)) {
                $this->guardarProductosRecomendados($analisisId, $data->productos_recomendados);
            }
            
            // Descontar crédito
            $this->descontarCredito($userId);
            
            $this->conn->commit();
            
            Response::success('Análisis guardado exitosamente', [
                'id_historial' => $analisisId,
                'fecha_analisis' => date('Y-m-d H:i:s')
            ], 201);
            
        } catch (Exception $e) {
            $this->conn->rollBack();
            error_log("Error guardando análisis: " . $e->getMessage());
            Response::serverError('Error guardando análisis');
        }
    }
    
    /**
     * Listar historial de análisis del usuario
     */
    public function listarHistorial() {
        $userId = Auth::getUserId();
        
        try {
            $query = "SELECT id_historial, tipo_piel, tono_piel, imperfecciones, manchas, acne, 
                             fecha_analisis, imagen_base64
                      FROM historial_analisis 
                      WHERE id_usuario = :user_id 
                      ORDER BY fecha_analisis DESC";
            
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
     * Obtener un análisis específico
     */
    public function obtener($analysisId) {
        $userId = Auth::getUserId();
        
        try {
            $query = "SELECT * FROM historial_analisis 
                      WHERE id_historial = :id AND id_usuario = :user_id";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $analysisId);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            
            $analisis = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($analisis) {
                Response::success('Análisis encontrado', $analisis);
            } else {
                Response::notFound('Análisis no encontrado');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error obteniendo análisis');
        }
    }
    
    /**
     * Obtener productos recomendados de un análisis
     */
    public function obtenerProductosRecomendados($analysisId) {
        $userId = Auth::getUserId();
        
        try {
            // Verificar que el análisis pertenece al usuario
            $checkQuery = "SELECT id_historial FROM historial_analisis 
                          WHERE id_historial = :id AND id_usuario = :user_id";
            $checkStmt = $this->conn->prepare($checkQuery);
            $checkStmt->bindParam(':id', $analysisId);
            $checkStmt->bindParam(':user_id', $userId);
            $checkStmt->execute();
            
            if ($checkStmt->rowCount() === 0) {
                Response::notFound('Análisis no encontrado');
            }
            
            // Obtener productos recomendados
            $query = "SELECT p.*, ap.orden, ap.razon_recomendacion
                      FROM productos p
                      INNER JOIN analisis_productos ap ON p.id_producto = ap.id_producto
                      WHERE ap.id_analisis = :analisis_id
                      ORDER BY ap.orden ASC";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':analisis_id', $analysisId);
            $stmt->execute();
            
            $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            Response::success('Productos recomendados obtenidos', $productos);
            
        } catch (Exception $e) {
            Response::serverError('Error obteniendo productos recomendados');
        }
    }
    
    /**
     * Métodos privados auxiliares
     */
    private function verificarCreditos($userId) {
        $query = "SELECT creditos_restantes FROM suscripciones 
                  WHERE id_usuario = :user_id AND activa = TRUE 
                  ORDER BY fecha_fin DESC LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // -1 significa ilimitado (plan premium)
        if ($result && ($result['creditos_restantes'] > 0 || $result['creditos_restantes'] == -1)) {
            return true;
        }
        
        return false;
    }
    
    private function descontarCredito($userId) {
        $query = "UPDATE suscripciones 
                  SET creditos_restantes = creditos_restantes - 1
                  WHERE id_usuario = :user_id 
                  AND activa = TRUE 
                  AND creditos_restantes > 0
                  ORDER BY fecha_fin DESC 
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        // Registrar en log de créditos
        $this->registrarLogCredito($userId, 'uso', -1);
    }
    
    private function registrarLogCredito($userId, $tipo, $cantidad) {
        // Obtener créditos actuales
        $query = "SELECT creditos_restantes FROM suscripciones 
                  WHERE id_usuario = :user_id AND activa = TRUE 
                  ORDER BY fecha_fin DESC LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $creditosActuales = $result ? $result['creditos_restantes'] : 0;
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
        $descripcion = $tipo === 'uso' ? 'Análisis de piel realizado' : 'Recarga de créditos';
        $logStmt->bindParam(':descripcion', $descripcion);
        $logStmt->execute();
    }
    
    private function guardarProductosRecomendados($analisisId, $productos) {
        $query = "INSERT INTO analisis_productos 
                  (id_analisis, id_producto, orden, razon_recomendacion)
                  VALUES 
                  (:analisis_id, :producto_id, :orden, :razon)";
        
        $stmt = $this->conn->prepare($query);
        
        $orden = 1;
        foreach ($productos as $producto) {
            $stmt->bindParam(':analisis_id', $analisisId);
            $stmt->bindParam(':producto_id', $producto->id_producto);
            $stmt->bindParam(':orden', $orden);
            $razon = $producto->razon_recomendacion ?? 'Recomendado para tu tipo de piel';
            $stmt->bindParam(':razon', $razon);
            $stmt->execute();
            $orden++;
        }
    }
}
?>