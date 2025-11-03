<?php
// controllers/CategoryController.php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../model/Category.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';

class CategoryController {
    
    private $conn;
    
    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
    }
    
    /**
     * Listar todas las categorías del usuario
     */
    public function listar() {
        $userId = Auth::getUserId();
        
        try {
            $category = new Category($this->conn);
            $category->id_usuario = $userId;
            
            $stmt = $category->getAllByUser();
            $categorias = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            Response::success('Categorías obtenidas', $categorias);
            
        } catch (Exception $e) {
            error_log("Error listando categorías: " . $e->getMessage());
            Response::serverError('Error obteniendo categorías');
        }
    }
    
    /**
     * Obtener una categoría específica
     */
    public function obtener($categoriaId) {
        $userId = Auth::getUserId();
        
        try {
            $category = new Category($this->conn);
            $category->id_categoria = $categoriaId;
            $category->id_usuario = $userId;
            
            if ($category->findById()) {
                $data = [
                    'id_categoria' => $category->id_categoria,
                    'nombre' => $category->nombre,
                    'fecha_creacion' => $category->fecha_creacion,
                    'total_productos' => $category->countProducts()
                ];
                
                Response::success('Categoría encontrada', $data);
            } else {
                Response::notFound('Categoría no encontrada');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error obteniendo categoría');
        }
    }
    
    /**
     * Crear nueva categoría
     */
    public function crear() {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        if (empty($data->nombre)) {
            Response::error('El nombre de la categoría es requerido');
        }
        
        try {
            $category = new Category($this->conn);
            $category->id_usuario = $userId;
            $category->nombre = $data->nombre;
            
            // Verificar si ya existe una categoría con ese nombre
            if ($category->nameExists()) {
                Response::error('Ya existe una categoría con ese nombre');
            }
            
            if ($category->create()) {
                Response::success('Categoría creada exitosamente', [
                    'id_categoria' => $category->id_categoria,
                    'nombre' => $category->nombre
                ], 201);
            } else {
                Response::serverError('Error creando categoría');
            }
            
        } catch (Exception $e) {
            error_log("Error creando categoría: " . $e->getMessage());
            Response::serverError('Error creando categoría');
        }
    }
    
    /**
     * Actualizar categoría existente
     */
    public function actualizar($categoriaId) {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        if (empty($data->nombre)) {
            Response::error('El nombre de la categoría es requerido');
        }
        
        try {
            $category = new Category($this->conn);
            $category->id_categoria = $categoriaId;
            $category->id_usuario = $userId;
            
            // Verificar que la categoría existe y pertenece al usuario
            if (!$category->findById()) {
                Response::notFound('Categoría no encontrada');
            }
            
            $category->nombre = $data->nombre;
            
            if ($category->update()) {
                Response::success('Categoría actualizada exitosamente');
            } else {
                Response::serverError('Error actualizando categoría');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error actualizando categoría');
        }
    }
    
    /**
     * Eliminar categoría
     */
    public function eliminar($categoriaId) {
        $userId = Auth::getUserId();
        
        try {
            $category = new Category($this->conn);
            $category->id_categoria = $categoriaId;
            $category->id_usuario = $userId;
            
            // Verificar que existe
            if (!$category->findById()) {
                Response::notFound('Categoría no encontrada');
            }
            
            // Verificar si tiene productos asociados
            $totalProductos = $category->countProducts();
            if ($totalProductos > 0) {
                Response::error(
                    "No se puede eliminar la categoría porque tiene {$totalProductos} productos asociados. " .
                    "Por favor, reasigna o elimina los productos primero.",
                    null,
                    409
                );
            }
            
            if ($category->delete()) {
                Response::success('Categoría eliminada exitosamente');
            } else {
                Response::serverError('Error eliminando categoría');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error eliminando categoría');
        }
    }
}
?>