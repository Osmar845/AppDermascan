<?php
// controllers/UserController.php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../model/User.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';

class UserController {
    
    private $conn;
    
    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
    }
    
    /**
     * Obtener perfil del usuario autenticado
     */
    public function obtenerPerfil() {
        $userId = Auth::getUserId();
        
        try {
            $user = new User($this->conn);
            $user->id_usuario = $userId;
            
            if ($user->findById()) {
                Response::success('Perfil obtenido', $user->getPublicData());
            } else {
                Response::notFound('Usuario no encontrado');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error obteniendo perfil');
        }
    }
    
    /**
     * Actualizar perfil del usuario
     */
    public function actualizarPerfil() {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        try {
            $user = new User($this->conn);
            $user->id_usuario = $userId;
            
            if (!$user->findById()) {
                Response::notFound('Usuario no encontrado');
            }
            
            // Actualizar solo campos permitidos
            if (isset($data->nombre)) {
                $user->nombre = $data->nombre;
            }
            
            if (isset($data->telefono)) {
                $user->telefono = $data->telefono;
            }
            
            if (isset($data->fecha_nacimiento)) {
                $user->fecha_nacimiento = $data->fecha_nacimiento;
            }
            
            if ($user->update()) {
                Response::success('Perfil actualizado exitosamente', $user->getPublicData());
            } else {
                Response::serverError('Error actualizando perfil');
            }
            
        } catch (Exception $e) {
            error_log("Error actualizando perfil: " . $e->getMessage());
            Response::serverError('Error actualizando perfil');
        }
    }
    
    /**
     * Cambiar contraseña
     */
    public function cambiarPassword() {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        // Validaciones
        if (empty($data->password_actual) || empty($data->password_nueva)) {
            Response::error('Contraseña actual y nueva son requeridas');
        }
        
        if (strlen($data->password_nueva) < 6) {
            Response::error('La nueva contraseña debe tener al menos 6 caracteres');
        }
        
        try {
            $user = new User($this->conn);
            $user->id_usuario = $userId;
            
            if (!$user->findById()) {
                Response::notFound('Usuario no encontrado');
            }
            
            // Obtener contraseña actual de la BD
            $query = "SELECT password FROM users WHERE id_usuario = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $userId);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Verificar contraseña actual
            if (!password_verify($data->password_actual, $row['password'])) {
                Response::error('La contraseña actual es incorrecta', null, 401);
            }
            
            // Cambiar contraseña
            if ($user->changePassword($data->password_nueva)) {
                Response::success('Contraseña actualizada exitosamente');
            } else {
                Response::serverError('Error actualizando contraseña');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error actualizando contraseña');
        }
    }
    
    /**
     * Eliminar cuenta (desactivar)
     */
    public function eliminarCuenta() {
        $userId = Auth::getUserId();
        $data = json_decode(file_get_contents("php://input"));
        
        // Verificar contraseña para confirmar
        if (empty($data->password)) {
            Response::error('Contraseña requerida para confirmar');
        }
        
        try {
            $user = new User($this->conn);
            $user->id_usuario = $userId;
            
            if (!$user->findById()) {
                Response::notFound('Usuario no encontrado');
            }
            
            // Obtener contraseña de la BD
            $query = "SELECT password FROM users WHERE id_usuario = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $userId);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Verificar contraseña
            if (!password_verify($data->password, $row['password'])) {
                Response::error('Contraseña incorrecta', null, 401);
            }
            
            // Desactivar cuenta
            if ($user->deactivate()) {
                // Desactivar todas las sesiones
                $sessionQuery = "UPDATE sesiones SET activa = FALSE WHERE id_usuario = :id";
                $sessionStmt = $this->conn->prepare($sessionQuery);
                $sessionStmt->bindParam(':id', $userId);
                $sessionStmt->execute();
                
                Response::success('Cuenta eliminada exitosamente');
            } else {
                Response::serverError('Error eliminando cuenta');
            }
            
        } catch (Exception $e) {
            Response::serverError('Error eliminando cuenta');
        }
    }
    
    /**
     * Obtener estadísticas del usuario
     */
    public function obtenerEstadisticas() {
        $userId = Auth::getUserId();
        
        try {
            // Total de productos
            $queryProductos = "SELECT COUNT(*) as total FROM productos 
                              WHERE id_usuario = :id AND activo = TRUE";
            $stmtProductos = $this->conn->prepare($queryProductos);
            $stmtProductos->bindParam(':id', $userId);
            $stmtProductos->execute();
            $productos = $stmtProductos->fetch(PDO::FETCH_ASSOC);
            
            // Total de análisis
            $queryAnalisis = "SELECT COUNT(*) as total FROM historial_analisis 
                             WHERE id_usuario = :id";
            $stmtAnalisis = $this->conn->prepare($queryAnalisis);
            $stmtAnalisis->bindParam(':id', $userId);
            $stmtAnalisis->execute();
            $analisis = $stmtAnalisis->fetch(PDO::FETCH_ASSOC);
            
            // Total de categorías
            $queryCategorias = "SELECT COUNT(*) as total FROM categorias 
                               WHERE id_usuario = :id";
            $stmtCategorias = $this->conn->prepare($queryCategorias);
            $stmtCategorias->bindParam(':id', $userId);
            $stmtCategorias->execute();
            $categorias = $stmtCategorias->fetch(PDO::FETCH_ASSOC);
            
            // Créditos disponibles
            $queryCreditos = "SELECT creditos_restantes FROM suscripciones 
                             WHERE id_usuario = :id AND activa = TRUE 
                             ORDER BY fecha_fin DESC LIMIT 1";
            $stmtCreditos = $this->conn->prepare($queryCreditos);
            $stmtCreditos->bindParam(':id', $userId);
            $stmtCreditos->execute();
            $creditos = $stmtCreditos->fetch(PDO::FETCH_ASSOC);
            
            $estadisticas = [
                'total_productos' => (int)$productos['total'],
                'total_analisis' => (int)$analisis['total'],
                'total_categorias' => (int)$categorias['total'],
                'creditos_disponibles' => $creditos ? (float)$creditos['creditos_restantes'] : 0.0
            ];
            
            Response::success('Estadísticas obtenidas', $estadisticas);
            
        } catch (Exception $e) {
            Response::serverError('Error obteniendo estadísticas');
        }
    }
}
?>