<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../utils/Email.php';

class AuthController {
    
    private $conn;
    private $emailService;
    
    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
        $this->emailService = new Email();
    }
    
    /**
     * Registrar nuevo usuario
     */
    public function register() {
        // Validar datos de entrada
        $data = json_decode(file_get_contents("php://input"));
        
        if (empty($data->nombre) || empty($data->email) || empty($data->password)) {
            Response::error('Todos los campos son requeridos');
            return;
        }
        
        // Validar formato de email
        if (!filter_var($data->email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Email inválido');
            return;
        }
        
        // Verificar si el email ya existe
        $query = "SELECT id_usuario FROM users WHERE email = :email";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':email', $data->email);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            Response::error('El email ya está registrado');
            return;
        }
        
        // Hash de la contraseña
        $passwordHash = password_hash($data->password, PASSWORD_BCRYPT);
        
        // Generar token de verificación
        $verificationToken = bin2hex(random_bytes(32));
        
        // Insertar usuario
        $query = "INSERT INTO users 
                  (nombre, email, password, fecha_nacimiento, telefono, token_verificacion) 
                  VALUES 
                  (:nombre, :email, :password, :fecha_nacimiento, :telefono, :token)";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':nombre', $data->nombre);
        $stmt->bindParam(':email', $data->email);
        $stmt->bindParam(':password', $passwordHash);
        $stmt->bindParam(':fecha_nacimiento', $data->fecha_nacimiento);
        $stmt->bindParam(':telefono', $data->telefono);
        $stmt->bindParam(':token', $verificationToken);
        
        if ($stmt->execute()) {
            $userId = $this->conn->lastInsertId();
            
            // Asignar plan gratuito por defecto
            $this->asignarPlanGratuito($userId);
            
            // Enviar email de verificación
            $this->emailService->enviarVerificacion(
                $data->email, 
                $data->nombre, 
                $verificationToken
            );
            
            Response::success(
                'Usuario registrado exitosamente. Revisa tu email para verificar tu cuenta.',
                [
                    'id_usuario' => $userId,
                    'nombre' => $data->nombre,
                    'email' => $data->email
                ],
                201
            );
            return;
        } else {
            Response::serverError('Error al registrar usuario');
            return;
        }
    }
    
    /**
     * Login de usuario
     */
    public function login() {
        $data = json_decode(file_get_contents("php://input"));
        
        if (empty($data->email) || empty($data->password)) {
            Response::error('Email y contraseña son requeridos');
        }
        
        // Buscar usuario
        $query = "SELECT id_usuario, nombre, email, password, email_verificado, activo 
                  FROM users WHERE email = :email";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':email', $data->email);
        $stmt->execute();
        
        if ($stmt->rowCount() == 0) {
            Response::error('Credenciales incorrectas', null, 401);
        }
        
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Verificar contraseña
        if (!password_verify($data->password, $user['password'])) {
            Response::error('Credenciales incorrectas', null, 401);
        }
        
        // Verificar si el usuario está activo
        if (!$user['activo']) {
            Response::error('Tu cuenta ha sido desactivada. Contacta al soporte.', null, 403);
        }
        
        // Verificar si el email está verificado
        if (!$user['email_verificado']) {
            Response::error('Debes verificar tu email antes de iniciar sesión', null, 403);
        }
        
        // Actualizar último acceso
        $updateQuery = "UPDATE users SET ultimo_acceso = NOW() WHERE id_usuario = :id";
        $updateStmt = $this->conn->prepare($updateQuery);
        $updateStmt->bindParam(':id', $user['id_usuario']);
        $updateStmt->execute();
        
        // Generar token de sesión (JWT simplificado o token aleatorio)
        $sessionToken = $this->generateSessionToken($user['id_usuario']);
        
        // Obtener créditos disponibles
        $creditos = $this->obtenerCreditosDisponibles($user['id_usuario']);
        
        Response::success('Login exitoso', [
            'usuario' => [
                'id_usuario' => $user['id_usuario'],
                'nombre' => $user['nombre'],
                'email' => $user['email']
            ],
            'token' => $sessionToken,
            'creditos_disponibles' => $creditos
        ]);
    }
    
    /**
     * Verificar email
     */
    public function verificarEmail() {
        $token = $_GET['token'] ?? null;
        
        if (!$token) {
            Response::error('Token no proporcionado');
        }
        
        $query = "UPDATE users 
                  SET email_verificado = TRUE, token_verificacion = NULL 
                  WHERE token_verificacion = :token";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':token', $token);
        
        if ($stmt->execute() && $stmt->rowCount() > 0) {
            Response::success('Email verificado exitosamente');
        } else {
            Response::error('Token inválido o expirado');
        }
    }

    public function validarTokenInterno($token) {
        $query = "UPDATE users 
                SET email_verificado = TRUE, token_verificacion = NULL 
                WHERE token_verificacion = :token";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':token', $token);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    
    /**
     * Métodos auxiliares privados
     */
    private function asignarPlanGratuito($userId) {
        $query = "INSERT INTO suscripciones 
                  (id_usuario, id_plan, fecha_inicio, fecha_fin, creditos_restantes, activa) 
                  VALUES 
                  (:user_id, 1, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY), 5, TRUE)";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
    }
    
    private function generateSessionToken($userId) {
        $token = bin2hex(random_bytes(32));
        
        $query = "INSERT INTO sesiones 
                  (id_usuario, token, fecha_expiracion, dispositivo, ip) 
                  VALUES 
                  (:user_id, :token, DATE_ADD(NOW(), INTERVAL 30 DAY), :dispositivo, :ip)";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':token', $token);
        $dispositivo = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $stmt->bindParam(':dispositivo', $dispositivo);
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $stmt->bindParam(':ip', $ip);
        $stmt->execute();
        
        return $token;
    }
    
    private function obtenerCreditosDisponibles($userId) {
        $query = "SELECT creditos_restantes 
                  FROM suscripciones 
                  WHERE id_usuario = :user_id AND activa = TRUE 
                  ORDER BY fecha_fin DESC 
                  LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? (float)$result['creditos_restantes'] : 0.0;
    }
}
?>