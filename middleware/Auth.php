<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/Response.php';

class Auth {
    
    /**
     * Verificar que el usuario está autenticado
     * Retorna el ID del usuario si está autenticado
     */
    public static function getUserId() {
        $token = self::getTokenFromHeader();
        
        if (!$token) {
            Response::unauthorized('Token no proporcionado');
        }
        
        $userId = self::validateToken($token);
        
        if (!$userId) {
            Response::unauthorized('Token inválido o expirado');
        }
        
        return $userId;
    }
    
    /**
     * Obtener token del header Authorization
     */
    private static function getTokenFromHeader() {
        $headers = getallheaders();
        
        if (isset($headers['Authorization'])) {
            // Formato: "Bearer TOKEN_AQUI"
            $authHeader = $headers['Authorization'];
            
            if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
                return $matches[1];
            }
        }
        
        return null;
    }
    
    /**
     * Validar token y obtener ID de usuario
     */
    private static function validateToken($token) {
        try {
            $database = new Database();
            $conn = $database->getConnection();
            
            // Buscar token en la tabla de sesiones
            $query = "SELECT s.id_usuario, s.fecha_expiracion, u.activo
                      FROM sesiones s
                      INNER JOIN users u ON s.id_usuario = u.id_usuario
                      WHERE s.token = :token AND s.activa = TRUE";
            
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':token', $token);
            $stmt->execute();
            
            $session = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$session) {
                return null;
            }
            
            // Verificar que no haya expirado
            if (strtotime($session['fecha_expiracion']) < time()) {
                // Desactivar sesión expirada
                self::deactivateToken($token, $conn);
                return null;
            }
            
            // Verificar que el usuario esté activo
            if (!$session['activo']) {
                return null;
            }
            
            return $session['id_usuario'];
            
        } catch (Exception $e) {
            error_log("Error validando token: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Desactivar token expirado
     */
    private static function deactivateToken($token, $conn) {
        try {
            $query = "UPDATE sesiones SET activa = FALSE WHERE token = :token";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':token', $token);
            $stmt->execute();
        } catch (Exception $e) {
            error_log("Error desactivando token: " . $e->getMessage());
        }
    }
    
    /**
     * Verificar si un usuario tiene permisos de administrador (opcional)
     */
    public static function isAdmin() {
        $userId = self::getUserId();
        
        try {
            $database = new Database();
            $conn = $database->getConnection();
            
            $query = "SELECT rol FROM users WHERE id_usuario = :id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':id', $userId);
            $stmt->execute();
            
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $user && $user['rol'] === 'admin';
            
        } catch (Exception $e) {
            return false;
        }
    }
}
?>