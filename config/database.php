<?php
// Cargar variables de entorno
require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

// Cargar .env
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

class Database {
    // Configuración desde variables de entorno
    private $host;
    private $db_name;
    private $username;
    private $password;
    private $charset;
    
    public $conn;
    
    public function __construct() {
        // Cargar configuración desde .env
        $this->host = $_ENV['DB_HOST'] ?? 'localhost';
        $this->db_name = $_ENV['DB_NAME'] ?? '';
        $this->username = $_ENV['DB_USER'] ?? '';
        $this->password = $_ENV['DB_PASS'] ?? '';
        $this->charset = $_ENV['DB_CHARSET'] ?? 'utf8mb4';
        
        // Validar que las variables existan
        if (empty($this->db_name) || empty($this->username)) {
            throw new Exception("Configuración de base de datos incompleta. Verifica tu archivo .env");
        }
    }
    
    // Obtener conexión a la base de datos
    public function getConnection() {
        $this->conn = null;
        
        try {
            $dsn = "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=" . $this->charset;
            
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . $this->charset
            ];
            
            $this->conn = new PDO($dsn, $this->username, $this->password, $options);
            
        } catch(PDOException $exception) {
            // En producción, NO mostrar el error real
            if ($_ENV['APP_DEBUG'] === 'true') {
                error_log("Error de conexión: " . $exception->getMessage());
                throw new Exception("Error de conexión: " . $exception->getMessage());
            } else {
                error_log("Error de conexión a BD: " . $exception->getMessage());
                throw new Exception("No se pudo conectar a la base de datos");
            }
        }
        
        return $this->conn;
    }
}
?>