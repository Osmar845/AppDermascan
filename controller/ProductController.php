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
            
            $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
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
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        // Validar datos requeridos
        if (empty($data->nombre)) {
            Response::error('El nombre del producto es requerido');
        }
        
        try {
            $query = "INSERT INTO productos 
                      (id_usuario, id_categoria, nombre, marca, descripcion, tipo_piel, uso_principal, 
                       presentacion, tamano, ingredientes, modo_uso, frecuencia_uso)
                      VALUES 
                      (:user_id, :categoria_id, :nombre, :marca, :descripcion, :tipo_piel, :uso_principal,
                       :presentacion, :tamano, :ingredientes, :modo_uso, :frecuencia_uso)";
            
            $stmt = $this->conn->prepare($query);
            
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':categoria_id', $data->id_categoria);
            $stmt->bindParam(':nombre', $data->nombre);
            $stmt->bindParam(':marca', $data->marca);
            $stmt->bindParam(':descripcion', $data->descripcion);
            $stmt->bindParam(':tipo_piel', $data->tipo_piel);
            $stmt->bindParam(':uso_principal', $data->uso_principal);
            $stmt->bindParam(':presentacion', $data->presentacion);
            $stmt->bindParam(':tamano', $data->tamano);
            $stmt->bindParam(':ingredientes', $data->ingredientes);
            $stmt->bindParam(':modo_uso', $data->modo_uso);
            $stmt->bindParam(':frecuencia_uso', $data->frecuencia_uso);
            
            if ($stmt->execute()) {
                $productoId = $this->conn->lastInsertId();
                
                Response::success('Producto creado exitosamente', [
                    'id_producto' => $productoId,
                    'nombre' => $data->nombre
                ], 201);
            } else {
                Response::serverError('Error creando producto');
            }
            
        } catch (Exception $e) {
            error_log("Error creando producto: " . $e->getMessage());
            Response::serverError('Error creando producto');
        }
    }
    
    /**
     * Actualizar producto existente
     */
    public function actualizar($productId) {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        try {
            // Verificar que el producto pertenece al usuario
            $checkQuery = "SELECT id_producto FROM productos WHERE id_producto = :id AND id_usuario = :user_id";
            $checkStmt = $this->conn->prepare($checkQuery);
            $checkStmt->bindParam(':id', $productId);
            $checkStmt->bindParam(':user_id', $userId);
            $checkStmt->execute();
            
            if ($checkStmt->rowCount() === 0) {
                Response::error('No tienes permiso para modificar este producto', null, 403);
            }
            
            // Actualizar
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
                      id_categoria = :categoria_id
                      WHERE id_producto = :id AND id_usuario = :user_id";
            
            $stmt = $this->conn->prepare($query);
            
            $stmt->bindParam(':nombre', $data->nombre);
            $stmt->bindParam(':marca', $data->marca);
            $stmt->bindParam(':descripcion', $data->descripcion);
            $stmt->bindParam(':tipo_piel', $data->tipo_piel);
            $stmt->bindParam(':uso_principal', $data->uso_principal);
            $stmt->bindParam(':presentacion', $data->presentacion);
            $stmt->bindParam(':tamano', $data->tamano);
            $stmt->bindParam(':ingredientes', $data->ingredientes);
            $stmt->bindParam(':modo_uso', $data->modo_uso);
            $stmt->bindParam(':frecuencia_uso', $data->frecuencia_uso);
            $stmt->bindParam(':categoria_id', $data->id_categoria);
            $stmt->bindParam(':id', $productId);
            $stmt->bindParam(':user_id', $userId);
            
            if ($stmt->execute()) {
                Response::success('Producto actualizado exitosamente');
            } else {
                Response::serverError('Error actualizando producto');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error actualizando producto');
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