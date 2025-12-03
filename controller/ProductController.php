<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';

class ProductController {
    
    private $conn;
    
    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
    }
    
    /**
     * Listar productos del usuario autenticado
     */
    public function listar() {
        $userId = Auth::getUserId();

        try {
            $query = "SELECT * FROM productos WHERE id_usuario = :user_id AND activo = TRUE ORDER BY fecha_alta DESC";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();

            $productos = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $productos[] = [
                    // ✅ CORREGIDO: Usar snake_case en todos los campos
                    'id_producto' => (int)$row['id_producto'],
                    'id_usuario' => (int)$row['id_usuario'],
                    'id_categoria' => (int)$row['id_categoria'],
                    'nombre' => $row['nombre'],
                    'marca' => $row['marca'],
                    'descripcion' => $row['descripcion'],
                    'presentacion' => $row['presentacion'],
                    'tamano' => $row['tamano'],
                    'uso_principal' => $row['uso_principal'],
                    'tipo_piel' => $row['tipo_piel'],
                    'ingredientes' => $row['ingredientes'],
                    'sin_fragancia' => (bool)$row['sin_fragancia'],
                    'libre_parabenos' => (bool)$row['libre_parabenos'],
                    'libre_siliconas' => (bool)$row['libre_siliconas'],
                    'libre_alcohol' => (bool)$row['libre_alcohol'],
                    'modo_uso' => $row['modo_uso'],
                    'frecuencia_uso' => $row['frecuencia_uso'],
                    'cantidad_sugerida' => $row['cantidad_sugerida'],
                    'subcategoria' => $row['subcategoria'],
                    'etiquetas' => $row['etiquetas'],
                    'fecha_alta' => date('c', strtotime($row['fecha_alta'])),
                    'activo' => (bool)$row['activo'],
                    'imagen_url' => $row['imagen_url'],
                    'codigo_barras' => $row['codigo_barras'],
                    'precio' => isset($row['precio']) ? (float)$row['precio'] : 0,
                    'pais_origen' => $row['pais_origen'],
                    'fecha_caducidad' => $row['fecha_caducidad'] ? date('c', strtotime($row['fecha_caducidad'])) : null,
                    'compatibilidad' => $row['compatibilidad'],
                    'contraindicaciones' => $row['contraindicaciones']
                ];
            }

            Response::success('Productos obtenidos', $productos);
        } catch (Exception $e) {
            error_log("Error listando productos: " . $e->getMessage());
            Response::serverError('Error obteniendo productos');
        }
    }
    
    /**
     * Obtener un producto específico
     */
    public function obtener($productId) {
        $userId = Auth::getUserId();
        
        try {
            $query = "SELECT * FROM productos WHERE id_producto = :id AND id_usuario = :user_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $productId);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            
            $producto = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($producto) {
                Response::success('Producto encontrado', $producto);
            } else {
                Response::notFound('Producto no encontrado');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error obteniendo producto');
        }
    }
    
    /**
     * Crear nuevo producto
     */
    public function crear() {
        try {
            error_log("===========================================");
            error_log("📦 PRODUCTOS: Creando nuevo producto");
            
            $userId = Auth::getUserId();
            error_log("👤 Usuario ID: $userId");
            
            $data = json_decode(file_get_contents("php://input"));
            
            if (!$data) {
                error_log("❌ JSON inválido");
                Response::error('Datos inválidos', null, 400);
                return;
            }
            
            error_log("📥 Datos recibidos: " . json_encode($data));
            
            // Validar campos requeridos
            if (empty($data->nombre)) {
                error_log("❌ Nombre es requerido");
                Response::error('Nombre es requerido', null, 400);
                return;
            }
            
            // Preparar query con TODOS los campos
            $query = "INSERT INTO productos (
                id_usuario, id_categoria, nombre, marca, descripcion, 
                presentacion, tamano, uso_principal, tipo_piel, ingredientes,
                sin_fragancia, libre_parabenos, libre_siliconas, libre_alcohol,
                modo_uso, frecuencia_uso, cantidad_sugerida,
                subcategoria, etiquetas, activo, imagen_url, codigo_barras,
                precio, pais_origen, fecha_alta, fecha_caducidad,
                compatibilidad, contraindicaciones
            ) VALUES (
                :id_usuario, :id_categoria, :nombre, :marca, :descripcion,
                :presentacion, :tamano, :uso_principal, :tipo_piel, :ingredientes,
                :sin_fragancia, :libre_parabenos, :libre_siliconas, :libre_alcohol,
                :modo_uso, :frecuencia_uso, :cantidad_sugerida,
                :subcategoria, :etiquetas, :activo, :imagen_url, :codigo_barras,
                :precio, :pais_origen, :fecha_alta, :fecha_caducidad,
                :compatibilidad, :contraindicaciones
            )";
            
            $stmt = $this->conn->prepare($query);
            
            // Bind de todos los parámetros con valores por defecto si son null
            $stmt->bindParam(':id_usuario', $userId);
            
            $idCategoria = $data->id_categoria ?? null;
            $stmt->bindParam(':id_categoria', $idCategoria);
            
            $nombre = $data->nombre;
            $stmt->bindParam(':nombre', $nombre);
            
            $marca = $data->marca ?? '';
            $stmt->bindParam(':marca', $marca);
            
            $descripcion = $data->descripcion ?? '';
            $stmt->bindParam(':descripcion', $descripcion);
            
            $presentacion = $data->presentacion ?? '';
            $stmt->bindParam(':presentacion', $presentacion);
            
            $tamano = $data->tamano ?? '';
            $stmt->bindParam(':tamano', $tamano);
            
            $usoPrincipal = $data->uso_principal ?? '';
            $stmt->bindParam(':uso_principal', $usoPrincipal);
            
            $tipoPiel = $data->tipo_piel ?? '';
            $stmt->bindParam(':tipo_piel', $tipoPiel);
            
            $ingredientes = $data->ingredientes ?? '';
            $stmt->bindParam(':ingredientes', $ingredientes);
            
            // ✅ IMPORTANTE: Convertir booleanos correctamente (TRUE/FALSE a 1/0)
            $sinFragancia = isset($data->sin_fragancia) && $data->sin_fragancia === true ? 1 : 0;
            $stmt->bindParam(':sin_fragancia', $sinFragancia, PDO::PARAM_INT);
            
            $libreParabenos = isset($data->libre_parabenos) && $data->libre_parabenos === true ? 1 : 0;
            $stmt->bindParam(':libre_parabenos', $libreParabenos, PDO::PARAM_INT);
            
            $libreSiliconas = isset($data->libre_siliconas) && $data->libre_siliconas === true ? 1 : 0;
            $stmt->bindParam(':libre_siliconas', $libreSiliconas, PDO::PARAM_INT);
            
            $libreAlcohol = isset($data->libre_alcohol) && $data->libre_alcohol === true ? 1 : 0;
            $stmt->bindParam(':libre_alcohol', $libreAlcohol, PDO::PARAM_INT);
            
            error_log("📋 Valores booleanos:");
            error_log("   - sin_fragancia: " . ($data->sin_fragancia ?? 'null') . " -> $sinFragancia");
            error_log("   - libre_parabenos: " . ($data->libre_parabenos ?? 'null') . " -> $libreParabenos");
            error_log("   - libre_siliconas: " . ($data->libre_siliconas ?? 'null') . " -> $libreSiliconas");
            error_log("   - libre_alcohol: " . ($data->libre_alcohol ?? 'null') . " -> $libreAlcohol");
            
            $modoUso = $data->modo_uso ?? '';
            $stmt->bindParam(':modo_uso', $modoUso);
            
            $frecuenciaUso = $data->frecuencia_uso ?? '';
            $stmt->bindParam(':frecuencia_uso', $frecuenciaUso);
            
            $cantidadSugerida = $data->cantidad_sugerida ?? '';
            $stmt->bindParam(':cantidad_sugerida', $cantidadSugerida);
            
            $subcategoria = $data->subcategoria ?? '';
            $stmt->bindParam(':subcategoria', $subcategoria);
            
            $etiquetas = $data->etiquetas ?? '';
            $stmt->bindParam(':etiquetas', $etiquetas);
            
            $activo = isset($data->activo) && $data->activo === true ? 1 : 0;
            $stmt->bindParam(':activo', $activo, PDO::PARAM_INT);
            
            $imagenUrl = $data->imagen_url ?? '';
            $stmt->bindParam(':imagen_url', $imagenUrl);
            
            $codigoBarras = $data->codigo_barras ?? '';
            $stmt->bindParam(':codigo_barras', $codigoBarras);
            
            $precio = isset($data->precio) ? (float)$data->precio : 0.00;
            $stmt->bindParam(':precio', $precio);
            
            $paisOrigen = $data->pais_origen ?? '';
            $stmt->bindParam(':pais_origen', $paisOrigen);
            
            // Fechas - convertir del formato C# a MySQL
            $fechaAlta = isset($data->fecha_alta) 
                ? date('Y-m-d H:i:s', strtotime($data->fecha_alta)) 
                : date('Y-m-d H:i:s');
            $stmt->bindParam(':fecha_alta', $fechaAlta);
            
            $fechaCaducidad = isset($data->fecha_caducidad) 
                ? date('Y-m-d', strtotime($data->fecha_caducidad))
                : null;
            $stmt->bindParam(':fecha_caducidad', $fechaCaducidad);
            
            $compatibilidad = $data->compatibilidad ?? '';
            $stmt->bindParam(':compatibilidad', $compatibilidad);
            
            $contraindicaciones = $data->contraindicaciones ?? '';
            $stmt->bindParam(':contraindicaciones', $contraindicaciones);
            
            error_log("📋 Valores a insertar:");
            error_log("   - nombre: $nombre");
            error_log("   - marca: $marca");
            error_log("   - descripcion: $descripcion");
            error_log("   - cantidad_sugerida: $cantidadSugerida");
            error_log("   - subcategoria: $subcategoria");
            error_log("   - etiquetas: $etiquetas");
            error_log("   - precio: $precio");
            error_log("   - pais_origen: $paisOrigen");
            error_log("   - codigo_barras: $codigoBarras");
            error_log("   - compatibilidad: $compatibilidad");
            error_log("   - contraindicaciones: $contraindicaciones");
            
            if ($stmt->execute()) {
                $productoId = $this->conn->lastInsertId();
                error_log("✅ Producto creado con ID: $productoId");
                
                $response = [
                    'id_producto' => (int)$productoId,
                    'nombre' => $nombre,
                    'marca' => $marca
                ];
                
                error_log("===========================================");
                Response::success('Producto creado exitosamente', $response, 201);
            } else {
                error_log("❌ Error ejecutando INSERT: " . implode(", ", $stmt->errorInfo()));
                error_log("===========================================");
                Response::serverError('Error creando producto');
            }
            
        } catch (Exception $e) {
            error_log("❌ Excepción en crear(): " . $e->getMessage());
            error_log("❌ Stack trace: " . $e->getTraceAsString());
            error_log("===========================================");
            Response::serverError('Error creando producto');
        }
    }
    
    /**
     * Actualizar producto existente
     */
    public function actualizar($productId) {
        $userId = Auth::getUserId();
        $rawData = file_get_contents("php://input");
        $data = json_decode($rawData);
        
        error_log("🧩 PUT producto: ID=$productId, UsuarioToken=$userId");
        error_log("📦 Datos recibidos (raw): " . substr($rawData, 0, 500));
        
        if (!$data) {
            error_log("❌ Error: No se pudo decodificar el JSON");
            Response::error('Datos inválidos', null, 400);
            return;
        }
        
        // ✅ FUNCIÓN AUXILIAR PARA CONVERTIR FECHAS
        $convertirFecha = function($fechaStr) {
            if (empty($fechaStr)) return null;
            
            try {
                // Intentar parsear la fecha ISO 8601
                $fecha = new DateTime($fechaStr);
                // Convertir a formato MySQL (YYYY-MM-DD)
                return $fecha->format('Y-m-d');
            } catch (Exception $e) {
                error_log("⚠️ Error parseando fecha '$fechaStr': " . $e->getMessage());
                return null;
            }
        };
        
        try {
            // Verificar que el producto pertenece al usuario
            $checkQuery = "SELECT id_producto FROM productos WHERE id_producto = :id AND id_usuario = :user_id";
            $checkStmt = $this->conn->prepare($checkQuery);
            $checkStmt->bindParam(':id', $productId);
            $checkStmt->bindParam(':user_id', $userId);
            $checkStmt->execute();
            
            if ($checkStmt->rowCount() === 0) {
                error_log("❌ Producto no encontrado o sin permiso");
                Response::error('No tienes permiso para modificar este producto', null, 403);
                return;
            }
            
            error_log("✅ Verificación de propiedad OK");
            
            // ✅ MAPEAR DE PascalCase A snake_case
            $nombre = $data->Nombre ?? $data->nombre ?? null;
            $marca = $data->Marca ?? $data->marca ?? null;
            $descripcion = $data->Descripcion ?? $data->descripcion ?? null;
            $tipo_piel = $data->TipoPiel ?? $data->tipo_piel ?? null;
            $uso_principal = $data->UsoPrincipal ?? $data->uso_principal ?? null;
            $presentacion = $data->Presentacion ?? $data->presentacion ?? null;
            $tamano = $data->Tamano ?? $data->tamano ?? null;
            $ingredientes = $data->Ingredientes ?? $data->ingredientes ?? null;
            $modo_uso = $data->ModoUso ?? $data->modo_uso ?? null;
            $frecuencia_uso = $data->FrecuenciaUso ?? $data->frecuencia_uso ?? null;
            $cantidad_sugerida = $data->CantidadSugerida ?? $data->cantidad_sugerida ?? null;
            $categoria_id = $data->CategoriaId ?? $data->id_categoria ?? null;
            $subcategoria = $data->Subcategoria ?? $data->subcategoria ?? null;
            $etiquetas = $data->Etiquetas ?? $data->etiquetas ?? null;
            $precio = $data->Precio ?? $data->precio ?? 0;
            $pais_origen = $data->PaisOrigen ?? $data->pais_origen ?? null;
            $codigo_barras = $data->CodigoBarras ?? $data->codigo_barras ?? null;
            $compatibilidad = $data->Compatibilidad ?? $data->compatibilidad ?? null;
            $contraindicaciones = $data->Contraindicaciones ?? $data->contraindicaciones ?? null;
            
            // ✅ CONVERTIR FECHAS AL FORMATO CORRECTO
            $fecha_caducidad_raw = $data->FechaCaducidad ?? $data->fecha_caducidad ?? null;
            $fecha_caducidad = $convertirFecha($fecha_caducidad_raw);
            
            error_log("📅 Fecha caducidad raw: " . ($fecha_caducidad_raw ?? 'NULL'));
            error_log("📅 Fecha caducidad convertida: " . ($fecha_caducidad ?? 'NULL'));
            
            // Booleanos
            $sin_fragancia = isset($data->SinFragancia) ? (bool)$data->SinFragancia : 
                            (isset($data->sin_fragancia) ? (bool)$data->sin_fragancia : false);
            $libre_parabenos = isset($data->LibreParabenos) ? (bool)$data->LibreParabenos : 
                            (isset($data->libre_parabenos) ? (bool)$data->libre_parabenos : false);
            $libre_siliconas = isset($data->LibreSiliconas) ? (bool)$data->LibreSiliconas : 
                            (isset($data->libre_siliconas) ? (bool)$data->libre_siliconas : false);
            $libre_alcohol = isset($data->LibreAlcohol) ? (bool)$data->LibreAlcohol : 
                            (isset($data->libre_alcohol) ? (bool)$data->libre_alcohol : false);
            $activo = isset($data->Activo) ? (bool)$data->Activo : 
                    (isset($data->activo) ? (bool)$data->activo : true);
            
            error_log("📝 Datos mapeados:");
            error_log("   - Nombre: $nombre");
            error_log("   - Marca: $marca");
            error_log("   - Descripcion: $descripcion");
            
            // Validaciones básicas
            if (empty($nombre)) {
                error_log("❌ Error: Nombre vacío");
                Response::error('El nombre del producto es obligatorio', null, 400);
                return;
            }
            
            // ✅ QUERY COMPLETA CON TODOS LOS CAMPOS
            $query = "UPDATE productos SET 
                    nombre = :nombre,
                    marca = :marca,
                    descripcion = :descripcion,
                    tipo_piel = :tipo_piel,
                    uso_principal = :uso_principal,
                    presentacion = :presentacion,
                    tamano = :tamano,
                    ingredientes = :ingredientes,
                    modo_uso = :modo_uso,
                    frecuencia_uso = :frecuencia_uso,
                    cantidad_sugerida = :cantidad_sugerida,
                    id_categoria = :categoria_id,
                    subcategoria = :subcategoria,
                    etiquetas = :etiquetas,
                    precio = :precio,
                    pais_origen = :pais_origen,
                    codigo_barras = :codigo_barras,
                    compatibilidad = :compatibilidad,
                    contraindicaciones = :contraindicaciones,
                    fecha_caducidad = :fecha_caducidad,
                    sin_fragancia = :sin_fragancia,
                    libre_parabenos = :libre_parabenos,
                    libre_siliconas = :libre_siliconas,
                    libre_alcohol = :libre_alcohol,
                    activo = :activo
                    WHERE id_producto = :id AND id_usuario = :user_id";
            
            $stmt = $this->conn->prepare($query);
            
            // Bind de todos los parámetros
            $stmt->bindParam(':nombre', $nombre);
            $stmt->bindParam(':marca', $marca);
            $stmt->bindParam(':descripcion', $descripcion);
            $stmt->bindParam(':tipo_piel', $tipo_piel);
            $stmt->bindParam(':uso_principal', $uso_principal);
            $stmt->bindParam(':presentacion', $presentacion);
            $stmt->bindParam(':tamano', $tamano);
            $stmt->bindParam(':ingredientes', $ingredientes);
            $stmt->bindParam(':modo_uso', $modo_uso);
            $stmt->bindParam(':frecuencia_uso', $frecuencia_uso);
            $stmt->bindParam(':cantidad_sugerida', $cantidad_sugerida);
            $stmt->bindParam(':categoria_id', $categoria_id);
            $stmt->bindParam(':subcategoria', $subcategoria);
            $stmt->bindParam(':etiquetas', $etiquetas);
            $stmt->bindParam(':precio', $precio);
            $stmt->bindParam(':pais_origen', $pais_origen);
            $stmt->bindParam(':codigo_barras', $codigo_barras);
            $stmt->bindParam(':compatibilidad', $compatibilidad);
            $stmt->bindParam(':contraindicaciones', $contraindicaciones);
            $stmt->bindParam(':fecha_caducidad', $fecha_caducidad);
            $stmt->bindParam(':sin_fragancia', $sin_fragancia, PDO::PARAM_BOOL);
            $stmt->bindParam(':libre_parabenos', $libre_parabenos, PDO::PARAM_BOOL);
            $stmt->bindParam(':libre_siliconas', $libre_siliconas, PDO::PARAM_BOOL);
            $stmt->bindParam(':libre_alcohol', $libre_alcohol, PDO::PARAM_BOOL);
            $stmt->bindParam(':activo', $activo, PDO::PARAM_BOOL);
            $stmt->bindParam(':id', $productId);
            $stmt->bindParam(':user_id', $userId);
            
            if ($stmt->execute()) {
                error_log("✅ Producto actualizado correctamente en BD");
                Response::success('Producto actualizado exitosamente', [
                    'id_producto' => (int)$productId
                ]);
            } else {
                $errorInfo = $stmt->errorInfo();
                error_log("❌ Error SQL: " . json_encode($errorInfo));
                Response::serverError('Error ejecutando la actualización');
            }
            
        } catch (Exception $e) {
            error_log("❌ Excepción en actualizar: " . $e->getMessage());
            error_log("❌ Trace: " . $e->getTraceAsString());
            Response::serverError('Error actualizando producto: ' . $e->getMessage());
        }
    }
    
    /**
     * Eliminar producto (soft delete)
     */
    public function eliminar($productId) {
        $userId = Auth::getUserId();
        
        try {
            $query = "UPDATE productos SET activo = FALSE 
                      WHERE id_producto = :id AND id_usuario = :user_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $productId);
            $stmt->bindParam(':user_id', $userId);
            
            if ($stmt->execute() && $stmt->rowCount() > 0) {
                Response::success('Producto eliminado exitosamente');
            } else {
                Response::notFound('Producto no encontrado');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error eliminando producto');
        }
    }
    
    /**
     * Listar categorías del usuario
     */
    public function listarCategorias() {
        $userId = Auth::getUserId();
        
        try {
            $query = "SELECT * FROM categorias WHERE id_usuario = :user_id ORDER BY nombre ASC";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            
            $categorias = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            Response::success('Categorías obtenidas', $categorias);
            
        } catch (Exception $e) {
            Response::serverError('Error obteniendo categorías');
        }
    }
    
    /**
     * Crear nueva categoría
     */
    public function crearCategoria() {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        if (empty($data->nombre)) {
            Response::error('El nombre de la categoría es requerido');
        }
        
        try {
            $query = "INSERT INTO categorias (id_usuario, nombre) VALUES (:user_id, :nombre)";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':nombre', $data->nombre);
            
            if ($stmt->execute()) {
                Response::success('Categoría creada', [
                    'id_categoria' => $this->conn->lastInsertId(),
                    'nombre' => $data->nombre
                ], 201);
            } else {
                Response::serverError('Error creando categoría');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error creando categoría');
        }
    }
}
?>