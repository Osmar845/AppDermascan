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
    // public function guardar() {
    //     $userId = Auth::getUserId();
    //     $data = json_decode(file_get_contents("php://input"));
        
    //     // Validar datos mínimos
    //     if (empty($data->tipo_piel)) {
    //         Response::error('Tipo de piel es requerido');
    //     }
        
    //     try {
    //         // Verificar créditos disponibles
    //         if (!$this->verificarCreditos($userId)) {
    //             Response::error('No tienes créditos disponibles', null, 402);
    //         }
            
    //         $this->conn->beginTransaction();
            
    //         // Guardar análisis
    //         $query = "INSERT INTO historial_analisis 
    //                   (id_usuario, tipo_piel, tono_piel, imperfecciones, manchas, acne, imagen_base64)
    //                   VALUES 
    //                   (:user_id, :tipo_piel, :tono_piel, :imperfecciones, :manchas, :acne, :imagen)";
            
    //         $stmt = $this->conn->prepare($query);
    //         $stmt->bindParam(':user_id', $userId);
    //         $stmt->bindParam(':tipo_piel', $data->tipo_piel);
    //         $stmt->bindParam(':tono_piel', $data->tono_piel ?? 'No especificado');
    //         $stmt->bindParam(':imperfecciones', $data->imperfecciones ?? 'No especificado');
    //         $stmt->bindParam(':manchas', $data->manchas ?? 'No especificado');
    //         $stmt->bindParam(':acne', $data->acne ?? 'No especificado');
    //         $stmt->bindParam(':imagen', $data->imagen_base64);
            
    //         if (!$stmt->execute()) {
    //             $this->conn->rollBack();
    //             Response::serverError('Error guardando análisis');
    //         }
            
    //         $analisisId = $this->conn->lastInsertId();
            
    //         // Guardar productos recomendados si existen
    //         if (!empty($data->productos_recomendados)) {
    //             $this->guardarProductosRecomendados($analisisId, $data->productos_recomendados);
    //         }
            
    //         // Descontar crédito
    //         $this->descontarCredito($userId);
            
    //         $this->conn->commit();
            
    //         Response::success('Análisis guardado exitosamente', [
    //             'id_historial' => $analisisId,
    //             'fecha_analisis' => date('Y-m-d H:i:s')
    //         ], 201);
            
    //     } catch (Exception $e) {
    //         $this->conn->rollBack();
    //         error_log("Error guardando análisis: " . $e->getMessage());
    //         Response::serverError('Error guardando análisis');
    //     }
    // }
    public function guardar() {
        error_log("===========================================");
        error_log("🔄 INICIO DE guardar()");
        error_log("===========================================");
        
        try {
            // Obtener usuario autenticado
            error_log("🔍 Obteniendo usuario con Auth::getUserId()...");
            $userId = Auth::getUserId();
            error_log("✅ Usuario ID obtenido: $userId");
            
            // Leer datos del body
            $jsonInput = file_get_contents("php://input");
            error_log("📦 Body recibido - Tamaño: " . strlen($jsonInput) . " bytes");
            
            $data = json_decode($jsonInput);
            
            if (!$data) {
                error_log("❌ Error decodificando JSON: " . json_last_error_msg());
                Response::error('Datos inválidos - JSON mal formado');
                return;
            }
            
            error_log("✅ JSON decodificado correctamente");
            error_log("📊 Datos recibidos: TipoPiel=" . ($data->TipoPiel ?? 'NULL') . 
                    ", TonoPiel=" . ($data->TonoPiel ?? 'NULL') .
                    ", UsuarioId=" . ($data->UsuarioId ?? 'NULL'));
            
            // Validar datos mínimos
            if (empty($data->TipoPiel)) {
                error_log("❌ Falta campo TipoPiel");
                Response::error('Tipo de piel es requerido');
                return;
            }
            
            // Verificar créditos disponibles
            error_log("💰 Verificando créditos para usuario: $userId");
            if (!$this->verificarCreditos($userId)) {
                error_log("❌ Usuario sin créditos");
                Response::error('No tienes créditos disponibles', null, 402);
                return;
            }
            error_log("✅ Usuario tiene créditos disponibles");
            
            $this->conn->beginTransaction();
            error_log("🔄 Transacción iniciada");
            
            // Guardar análisis
            $query = "INSERT INTO historial_analisis 
                    (id_usuario, tipo_piel, tono_piel, imperfecciones, manchas, acne, imagen_base64)
                    VALUES 
                    (:user_id, :tipo_piel, :tono_piel, :imperfecciones, :manchas, :acne, :imagen)";
            
            error_log("📝 Query preparada");
            
            $stmt = $this->conn->prepare($query);
            
            // Preparar valores
            $tipoPiel = $data->TipoPiel ?? 'No especificado';
            $tonoPiel = $data->TonoPiel ?? 'No especificado';
            $imperfecciones = $data->Imperfecciones ?? 'No especificado';
            $manchas = $data->Manchas ?? 'No especificado';
            $acne = $data->Acne ?? 'No especificado';
            $imagen = $data->ImagenBase64 ?? null;
            
            error_log("📋 Valores a insertar:");
            error_log("   - user_id: $userId");
            error_log("   - tipo_piel: $tipoPiel");
            error_log("   - tono_piel: $tonoPiel");
            error_log("   - imagen_base64 size: " . (strlen($imagen ?? '') / 1024) . " KB");
            
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':tipo_piel', $tipoPiel);
            $stmt->bindParam(':tono_piel', $tonoPiel);
            $stmt->bindParam(':imperfecciones', $imperfecciones);
            $stmt->bindParam(':manchas', $manchas);
            $stmt->bindParam(':acne', $acne);
            $stmt->bindParam(':imagen', $imagen);
            
            error_log("🔄 Ejecutando INSERT...");
            
            if (!$stmt->execute()) {
                error_log("❌ Error en execute(): " . implode(", ", $stmt->errorInfo()));
                $this->conn->rollBack();
                Response::serverError('Error guardando análisis');
                return;
            }
            
            $analisisId = $this->conn->lastInsertId();
            error_log("✅ Análisis insertado con ID: $analisisId");
            
            // Guardar productos recomendados si existen
            if (!empty($data->productos_recomendados)) {
                error_log("📦 Guardando productos recomendados...");
                $this->guardarProductosRecomendados($analisisId, $data->productos_recomendados);
            }
            
            // Descontar crédito
            error_log("💰 Descontando crédito...");
            $this->descontarCredito($userId);
            
            $this->conn->commit();
            error_log("✅ Transacción confirmada");
            
            // ✅ PREPARAR RESPUESTA CON TIPOS CORRECTOS
            $response = [
                'idHistorial' => (int)$analisisId,  // ← Convertido a INT
                'UsuarioId' => (int)$userId,        // ← Convertido a INT
                'TipoPiel' => $tipoPiel,
                'TonoPiel' => $tonoPiel,
                'Imperfecciones' => $imperfecciones,
                'Manchas' => $manchas,
                'Acne' => $acne,
                'FechaAnalisis' => date('c') // ← Corregido para que lo acepte C# del lado del cliente
            ];

            error_log("✅ Enviando respuesta exitosa");
            error_log("📦 Response: " . json_encode($response));
            error_log("===========================================");

            Response::success('Análisis guardado exitosamente', $response, 201);
            
        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
                error_log("🔄 Transacción revertida");
            }
            error_log("❌ EXCEPCIÓN en guardar(): " . $e->getMessage());
            error_log("❌ Stack trace: " . $e->getTraceAsString());
            error_log("===========================================");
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
            
            $historial = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                // ✅ CONVERTIR TIPOS CORRECTAMENTE
                $historial[] = [
                    'idHistorial' => (int)$row['id_historial'],
                    'UsuarioId' => (int)$userId,
                    'TipoPiel' => $row['tipo_piel'],
                    'TonoPiel' => $row['tono_piel'],
                    'Imperfecciones' => $row['imperfecciones'],
                    'Manchas' => $row['manchas'],
                    'Acne' => $row['acne'],
                    'FechaAnalisis' => date('c', strtotime($row['fecha_analisis'])),
                    'ImagenBase64' => $row['imagen_base64']
                ];
            }
            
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
                // ✅ CONVERTIR TIPOS CORRECTAMENTE
                $response = [
                    'idHistorial' => (int)$analisis['id_historial'],
                    'UsuarioId' => (int)$analisis['id_usuario'],
                    'TipoPiel' => $analisis['tipo_piel'],
                    'TonoPiel' => $analisis['tono_piel'],
                    'Imperfecciones' => $analisis['imperfecciones'],
                    'Manchas' => $analisis['manchas'],
                    'Acne' => $analisis['acne'],
                    'FechaAnalisis' => date('c', strtotime($analisis['fecha_analisis'])),
                    'ImagenBase64' => $analisis['imagen_base64']
                ];
                
                Response::success('Análisis encontrado', $response);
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