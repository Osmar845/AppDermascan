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
     * ✅ NUEVO MÉTODO: Listar todos los productos externos disponibles
     */
    public function listarProductosExternos() {
        try {
            error_log("📦 Listando productos externos...");
            
            $query = "SELECT * FROM productos_externos ORDER BY nombre ASC";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            
            $productos = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $productos[] = [
                    'id_producto_externo' => (int)$row['id_producto_externo'],
                    'nombre' => $row['nombre'],
                    'marca' => $row['marca'],
                    'categoria' => $row['categoria'],
                    'tipo_uso' => $row['tipo_uso'],
                    'ingredientes_clave' => $row['ingredientes_clave'],
                    'beneficios' => $row['beneficios'],
                    'precio_aproximado' => (float)$row['precio_aproximado']
                ];
            }
            
            error_log("✅ " . count($productos) . " productos externos encontrados");
            Response::success('Productos externos obtenidos', $productos);
            
        } catch (Exception $e) {
            error_log("❌ Error listando productos externos: " . $e->getMessage());
            Response::serverError('Error obteniendo productos externos');
        }
    }
    
    /**
     * Guardar nuevo análisis
     */
    public function guardar() {
        error_log("===========================================");
        error_log("📄 INICIO DE guardar() - CON PRODUCTOS EXTERNOS");
        error_log("===========================================");
        
        try {
            $userId = Auth::getUserId();
            error_log("✅ Usuario ID obtenido: $userId");
            
            $jsonInput = file_get_contents("php://input");
            $data = json_decode($jsonInput);
            
            if (!$data) {
                error_log("❌ Error decodificando JSON: " . json_last_error_msg());
                Response::error('Datos inválidos - JSON mal formado');
                return;
            }
            
            error_log("📊 Datos recibidos: TipoPiel=" . ($data->TipoPiel ?? 'NULL'));
            
            if (empty($data->TipoPiel)) {
                error_log("❌ Falta campo TipoPiel");
                Response::error('Tipo de piel es requerido');
                return;
            }
            
            // Verificar créditos
            if (!$this->verificarCreditos($userId)) {
                error_log("❌ Usuario sin créditos");
                Response::error('No tienes créditos disponibles', null, 402);
                return;
            }
            
            $this->conn->beginTransaction();
            error_log("🔄 Transacción iniciada");
            
            // 1️⃣ GUARDAR ANÁLISIS
            $query = "INSERT INTO historial_analisis 
                    (id_usuario, tipo_piel, tono_piel, imperfecciones, manchas, acne, imagen_base64)
                    VALUES 
                    (:user_id, :tipo_piel, :tono_piel, :imperfecciones, :manchas, :acne, :imagen)";
            
            $stmt = $this->conn->prepare($query);
            
            $tipoPiel = $data->TipoPiel ?? 'No especificado';
            $tonoPiel = $data->TonoPiel ?? 'No especificado';
            $imperfecciones = $data->Imperfecciones ?? 'No especificado';
            $manchas = $data->Manchas ?? 'No especificado';
            $acne = $data->Acne ?? 'No especificado';
            $imagen = $data->ImagenBase64 ?? null;
            
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':tipo_piel', $tipoPiel);
            $stmt->bindParam(':tono_piel', $tonoPiel);
            $stmt->bindParam(':imperfecciones', $imperfecciones);
            $stmt->bindParam(':manchas', $manchas);
            $stmt->bindParam(':acne', $acne);
            $stmt->bindParam(':imagen', $imagen);
            
            if (!$stmt->execute()) {
                error_log("❌ Error en execute(): " . implode(", ", $stmt->errorInfo()));
                $this->conn->rollBack();
                Response::serverError('Error guardando análisis');
                return;
            }
            
            $analisisId = $this->conn->lastInsertId();
            error_log("✅ Análisis insertado con ID: $analisisId");
            
            // 2️⃣ GUARDAR PRODUCTOS DEL USUARIO SI EXISTEN
            if (!empty($data->productos_recomendados)) {
                error_log("📦 Guardando " . count($data->productos_recomendados) . " productos del usuario...");
                $this->guardarProductosRecomendados($analisisId, $data->productos_recomendados);
            } else {
                error_log("⚠️ No se recibieron productos del usuario");
            }
            
            // 3️⃣ GUARDAR PRODUCTOS EXTERNOS SI EXISTEN
            if (!empty($data->productos_externos)) {
                error_log("📦 Guardando " . count($data->productos_externos) . " productos externos...");
                $this->guardarProductosExternos($analisisId, $data->productos_externos);
            } else {
                error_log("⚠️ No se recibieron productos externos");
            }
            
            // 4️⃣ DESCONTAR CRÉDITO
            $this->descontarCredito($userId);
            
            $this->conn->commit();
            error_log("✅ Transacción confirmada");
            
            // PREPARAR RESPUESTA
            $response = [
                'idHistorial' => (int)$analisisId,
                'UsuarioId' => (int)$userId,
                'TipoPiel' => $tipoPiel,
                'TonoPiel' => $tonoPiel,
                'Imperfecciones' => $imperfecciones,
                'Manchas' => $manchas,
                'Acne' => $acne,
                'FechaAnalisis' => date('c')
            ];

            error_log("✅ Enviando respuesta exitosa");
            error_log("===========================================");

            Response::success('Análisis guardado exitosamente', $response, 201);
            
        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log("❌ EXCEPCIÓN: " . $e->getMessage());
            error_log("===========================================");
            Response::serverError('Error guardando análisis');
        }
    }
    
    /**
     * ✅ MÉTODO: Guardar productos externos
     */
    private function guardarProductosExternos($analisisId, $productos) {
        try {
            error_log("📦 Iniciando guardado de productos externos...");
            error_log("📦 Tipo de datos recibidos: " . gettype($productos));
            error_log("📦 Contenido: " . json_encode($productos));
            
            foreach ($productos as $producto) {
                error_log("   🔍 Procesando producto: " . json_encode($producto));
                // 1️⃣ INSERTAR O ACTUALIZAR PRODUCTO EN productos_externos
                $queryProducto = "INSERT INTO productos_externos 
                                (nombre, marca, categoria, tipo_uso, ingredientes_clave, beneficios, precio_aproximado)
                                VALUES 
                                (:nombre, :marca, :categoria, :tipo_uso, :ingredientes, :beneficios, :precio)
                                ON DUPLICATE KEY UPDATE 
                                categoria = VALUES(categoria),
                                tipo_uso = VALUES(tipo_uso),
                                ingredientes_clave = VALUES(ingredientes_clave),
                                beneficios = VALUES(beneficios),
                                precio_aproximado = VALUES(precio_aproximado)";
                
                $stmtProd = $this->conn->prepare($queryProducto);
                $stmtProd->bindParam(':nombre', $producto->Nombre);
                $stmtProd->bindParam(':marca', $producto->Marca);
                $stmtProd->bindParam(':categoria', $producto->Categoria);
                $stmtProd->bindParam(':tipo_uso', $producto->TipoUso);
                $stmtProd->bindParam(':ingredientes', $producto->IngredientesClave);
                $stmtProd->bindParam(':beneficios', $producto->Beneficios);
                $stmtProd->bindParam(':precio', $producto->PrecioAproximado);
                $stmtProd->execute();
                
                // Obtener ID del producto (insertado o existente)
                $productoId = $this->conn->lastInsertId();
                if ($productoId == 0) {
                    $queryBuscar = "SELECT id_producto_externo FROM productos_externos 
                                  WHERE nombre = :nombre AND marca = :marca LIMIT 1";
                    $stmtBuscar = $this->conn->prepare($queryBuscar);
                    $stmtBuscar->bindParam(':nombre', $producto->Nombre);
                    $stmtBuscar->bindParam(':marca', $producto->Marca);
                    $stmtBuscar->execute();
                    $row = $stmtBuscar->fetch(PDO::FETCH_ASSOC);
                    $productoId = $row['id_producto_externo'];
                }
                
                error_log("   ✅ Producto ID: $productoId - {$producto->Nombre}");
                
                // 2️⃣ RELACIONAR CON EL ANÁLISIS
                $queryRelacion = "INSERT INTO analisis_productos_externos 
                                (id_analisis, id_producto_externo, razon_recomendacion, orden)
                                VALUES 
                                (:analisis_id, :producto_id, :razon, :orden)
                                ON DUPLICATE KEY UPDATE 
                                razon_recomendacion = VALUES(razon_recomendacion)";
                
                $stmtRel = $this->conn->prepare($queryRelacion);
                $stmtRel->bindParam(':analisis_id', $analisisId);
                $stmtRel->bindParam(':producto_id', $productoId);
                $stmtRel->bindParam(':razon', $producto->RazonRecomendacion);
                $stmtRel->bindParam(':orden', $producto->Orden);
                $stmtRel->execute();
                
                error_log("   ✅ Relación creada con análisis");
            }
            
            error_log("✅ Todos los productos externos guardados");
        } catch (Exception $e) {
            error_log("❌ Error guardando productos externos: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Listar historial
     */
    public function listarHistorial() {
        try {
            $userId = Auth::getUserId();

            $page = isset($_GET['page']) ? intval($_GET['page']) : null;
            $limit = isset($_GET['limit']) ? intval($_GET['limit']) : null;

            if ($page && $limit) {
                return $this->listarHistorialPaginado($userId, $page, $limit);
            }

            return $this->listarHistorialCompleto($userId);

        } catch (Exception $e) {
            Response::serverError("Error en listarHistorial");
        }
    }

    /**
     * Listar historial (Completo)
     */
    public function listarHistorialCompleto() {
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
                $analisisId = (int)$row['id_historial'];
                
                $productosExternos = $this->obtenerProductosExternosPorAnalisis($analisisId);
                
                $historial[] = [
                    'idHistorial' => $analisisId,
                    'UsuarioId' => (int)$userId,
                    'TipoPiel' => $row['tipo_piel'],
                    'TonoPiel' => $row['tono_piel'],
                    'Imperfecciones' => $row['imperfecciones'],
                    'Manchas' => $row['manchas'],
                    'Acne' => $row['acne'],
                    'FechaAnalisis' => date('c', strtotime($row['fecha_analisis'])),
                    'ImagenBase64' => $row['imagen_base64'],
                    'productos_externos' => $productosExternos
                ];
            }
            
            Response::success('Historial obtenido', $historial);
            
        } catch (Exception $e) {
            error_log("❌ Error listando historial: " . $e->getMessage());
            Response::serverError('Error obteniendo historial');
        }
    }

    /**
     * Listar historial paginado
     */
    public function listarHistorialPaginado() {
        try {
            $userId = Auth::getUserId();

            $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
            $limit = isset($_GET['limit']) ? max(1, intval($_GET['limit'])) : 10;

            $offset = ($page - 1) * $limit;

            $countQuery = "SELECT COUNT(*) AS total 
                        FROM historial_analisis 
                        WHERE id_usuario = :user_id";
            $countStmt = $this->conn->prepare($countQuery);
            $countStmt->bindParam(':user_id', $userId);
            $countStmt->execute();
            $total = intval($countStmt->fetch(PDO::FETCH_ASSOC)['total']);

            $query = "SELECT id_historial, tipo_piel, tono_piel, imperfecciones, manchas, acne, 
                            fecha_analisis, imagen_base64
                    FROM historial_analisis 
                    WHERE id_usuario = :user_id 
                    ORDER BY fecha_analisis DESC
                    LIMIT :limit OFFSET :offset";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            $items = [];

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $analisisId = (int)$row['id_historial'];
                $productosExternos = $this->obtenerProductosExternosPorAnalisis($analisisId);
                
                $items[] = [
                    'idHistorial' => $analisisId,
                    'UsuarioId' => (int)$userId,
                    'TipoPiel' => $row['tipo_piel'],
                    'TonoPiel' => $row['tono_piel'],
                    'Imperfecciones' => $row['imperfecciones'],
                    'Manchas' => $row['manchas'],
                    'Acne' => $row['acne'],
                    'FechaAnalisis' => date('c', strtotime($row['fecha_analisis'])),
                    'ImagenBase64' => $row['imagen_base64'],
                    'productos_externos' => $productosExternos
                ];
            }

            $response = [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'has_more' => ($page * $limit) < $total,
                'items' => $items
            ];

            Response::success('Historial paginado obtenido', $response);

        } catch (Exception $e) {
            Response::serverError("Error obteniendo historial paginado: " . $e->getMessage());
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
     * ✅ MÉTODO: Obtener productos externos de un análisis
     */
    private function obtenerProductosExternosPorAnalisis($analisisId) {
        try {
            $query = "SELECT pe.*, ape.razon_recomendacion, ape.orden
                      FROM productos_externos pe
                      INNER JOIN analisis_productos_externos ape 
                      ON pe.id_producto_externo = ape.id_producto_externo
                      WHERE ape.id_analisis = :analisis_id
                      ORDER BY ape.orden ASC";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':analisis_id', $analisisId);
            $stmt->execute();
            
            $productos = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $productos[] = [
                    'Nombre' => $row['nombre'],
                    'Marca' => $row['marca'],
                    'Categoria' => $row['categoria'],
                    'TipoUso' => $row['tipo_uso'],
                    'RazonRecomendacion' => $row['razon_recomendacion'],
                    'IngredientesClave' => $row['ingredientes_clave'],
                    'Beneficios' => $row['beneficios'],
                    'PrecioAproximado' => (float)$row['precio_aproximado'],
                    'Orden' => (int)$row['orden']
                ];
            }
            
            return $productos;
        } catch (Exception $e) {
            error_log("❌ Error obteniendo productos externos: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener productos externos recomendados de un análisis
     */
    public function obtenerProductosExternosRecomendados($analysisId) {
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
                return;
            }
            
            // Obtener productos externos
            $query = "SELECT pe.*, ape.razon_recomendacion, ape.orden
                    FROM productos_externos pe
                    INNER JOIN analisis_productos_externos ape 
                    ON pe.id_producto_externo = ape.id_producto_externo
                    WHERE ape.id_analisis = :analisis_id
                    ORDER BY ape.orden ASC";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':analisis_id', $analysisId);
            $stmt->execute();
            
            $productos = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $productos[] = [
                    'id_producto_externo' => (int)$row['id_producto_externo'],
                    'Nombre' => $row['nombre'],
                    'Marca' => $row['marca'],
                    'Categoria' => $row['categoria'],
                    'TipoUso' => $row['tipo_uso'],
                    'RazonRecomendacion' => $row['razon_recomendacion'],
                    'IngredientesClave' => $row['ingredientes_clave'],
                    'Beneficios' => $row['beneficios'],
                    'PrecioAproximado' => (float)$row['precio_aproximado'],
                    'Orden' => (int)$row['orden']
                ];
            }
            
            error_log("✅ " . count($productos) . " productos externos encontrados para análisis $analysisId");
            Response::success('Productos externos obtenidos', $productos);
            
        } catch (Exception $e) {
            error_log("❌ Error obteniendo productos externos: " . $e->getMessage());
            Response::serverError('Error obteniendo productos externos');
        }
    }
    
    /**
     * Obtener productos recomendados de un análisis
     */
    public function obtenerProductosRecomendados($analysisId) {
        $userId = Auth::getUserId();
        
        try {
            $checkQuery = "SELECT id_historial FROM historial_analisis 
                        WHERE id_historial = :id AND id_usuario = :user_id";
            $checkStmt = $this->conn->prepare($checkQuery);
            $checkStmt->bindParam(':id', $analysisId);
            $checkStmt->bindParam(':user_id', $userId);
            $checkStmt->execute();
            
            if ($checkStmt->rowCount() === 0) {
                Response::notFound('Análisis no encontrado');
                return;
            }
            
            $query = "SELECT p.*, ap.orden, ap.razon_recomendacion
                    FROM productos p
                    INNER JOIN analisis_productos ap ON p.id_producto = ap.id_producto
                    WHERE ap.id_analisis = :analisis_id
                    ORDER BY ap.orden ASC";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':analisis_id', $analysisId);
            $stmt->execute();
            
            $productos = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $productos[] = [
                    'idProducto' => (int)$row['id_producto'],
                    'UserId' => (int)$row['id_usuario'],
                    'CategoriaId' => isset($row['id_categoria']) ? (int)$row['id_categoria'] : null,
                    'Nombre' => $row['nombre'],
                    'Marca' => $row['marca'],
                    'Descripcion' => $row['descripcion'] ?? '',
                    'Presentacion' => $row['presentacion'] ?? '',
                    'Tamano' => $row['tamano'] ?? '',
                    'UsoPrincipal' => $row['uso_principal'] ?? '',
                    'TipoPiel' => $row['tipo_piel'] ?? '',
                    'Ingredientes' => $row['ingredientes'] ?? '',
                    
                    // ✅ CONVERTIR BOOLEANOS CORRECTAMENTE
                    'SinFragancia' => (bool)$row['sin_fragancia'],
                    'LibreParabenos' => (bool)$row['libre_parabenos'],
                    'LibreSiliconas' => (bool)$row['libre_siliconas'],
                    'LibreAlcohol' => (bool)$row['libre_alcohol'],
                    'Activo' => (bool)$row['activo'],
                    
                    'ModoUso' => $row['modo_uso'] ?? '',
                    'FrecuenciaUso' => $row['frecuencia_uso'] ?? '',
                    'CantidadSugerida' => $row['cantidad_sugerida'] ?? '',
                    'Subcategoria' => $row['subcategoria'] ?? '',
                    'Etiquetas' => $row['etiquetas'] ?? '',
                    'FechaAlta' => isset($row['fecha_alta']) ? date('c', strtotime($row['fecha_alta'])) : null,
                    'ImagenUrl' => $row['imagen_url'] ?? null,
                    'CodigoBarras' => $row['codigo_barras'] ?? '',
                    'Precio' => isset($row['precio']) ? (float)$row['precio'] : 0,
                    'PaisOrigen' => $row['pais_origen'] ?? '',
                    'FechaCaducidad' => isset($row['fecha_caducidad']) ? date('c', strtotime($row['fecha_caducidad'])) : null,
                    'Compatibilidad' => $row['compatibilidad'] ?? '',
                    'Contraindicaciones' => $row['contraindicaciones'] ?? '',
                    
                    // Campos adicionales del análisis
                    'Orden' => (int)$row['orden'],
                    'RazonRecomendacion' => $row['razon_recomendacion'] ?? ''
                ];
            }
            
            error_log("✅ " . count($productos) . " productos del usuario encontrados para análisis $analysisId");
            Response::success('Productos recomendados obtenidos', $productos);
            
        } catch (Exception $e) {
            error_log("❌ Error obteniendo productos recomendados: " . $e->getMessage());
            Response::serverError('Error obteniendo productos recomendados');
        }
    }
    
    // Métodos auxiliares
    private function verificarCreditos($userId) {
        $query = "SELECT creditos_restantes FROM suscripciones 
                  WHERE id_usuario = :user_id AND activa = TRUE 
                  ORDER BY fecha_fin DESC LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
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
        
        $this->registrarLogCredito($userId, 'uso', -1);
    }
    
    private function registrarLogCredito($userId, $tipo, $cantidad) {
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