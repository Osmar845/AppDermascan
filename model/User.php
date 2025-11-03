<?php
// models/User.php

class User {
    
    private $conn;
    private $table_name = "users";
    
    // Propiedades del objeto
    public $id_usuario;
    public $nombre;
    public $fecha_nacimiento;
    public $telefono;
    public $email;
    public $password;
    public $email_verificado;
    public $token_verificacion;
    public $fecha_registro;
    public $ultimo_acceso;
    public $activo;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    /**
     * Crear nuevo usuario
     */
    public function create() {
        $query = "INSERT INTO " . $this->table_name . "
                  SET nombre = :nombre,
                      fecha_nacimiento = :fecha_nacimiento,
                      telefono = :telefono,
                      email = :email,
                      password = :password,
                      token_verificacion = :token";
        
        $stmt = $this->conn->prepare($query);
        
        // Sanitizar
        $this->nombre = htmlspecialchars(strip_tags($this->nombre));
        $this->email = htmlspecialchars(strip_tags($this->email));
        $this->telefono = htmlspecialchars(strip_tags($this->telefono));
        
        // Hash de contraseña
        $password_hash = password_hash($this->password, PASSWORD_BCRYPT);
        
        // Bind
        $stmt->bindParam(":nombre", $this->nombre);
        $stmt->bindParam(":fecha_nacimiento", $this->fecha_nacimiento);
        $stmt->bindParam(":telefono", $this->telefono);
        $stmt->bindParam(":email", $this->email);
        $stmt->bindParam(":password", $password_hash);
        $stmt->bindParam(":token", $this->token_verificacion);
        
        if ($stmt->execute()) {
            $this->id_usuario = $this->conn->lastInsertId();
            return true;
        }
        
        return false;
    }
    
    /**
     * Buscar usuario por email
     */
    public function findByEmail() {
        $query = "SELECT id_usuario, nombre, email, password, email_verificado, activo
                  FROM " . $this->table_name . "
                  WHERE email = :email
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":email", $this->email);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($row) {
            $this->id_usuario = $row['id_usuario'];
            $this->nombre = $row['nombre'];
            $this->email = $row['email'];
            $this->password = $row['password'];
            $this->email_verificado = $row['email_verificado'];
            $this->activo = $row['activo'];
            return true;
        }
        
        return false;
    }
    
    /**
     * Buscar usuario por ID
     */
    public function findById() {
        $query = "SELECT id_usuario, nombre, email, fecha_nacimiento, telefono, 
                         email_verificado, fecha_registro, ultimo_acceso, activo
                  FROM " . $this->table_name . "
                  WHERE id_usuario = :id
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_usuario);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($row) {
            $this->nombre = $row['nombre'];
            $this->email = $row['email'];
            $this->fecha_nacimiento = $row['fecha_nacimiento'];
            $this->telefono = $row['telefono'];
            $this->email_verificado = $row['email_verificado'];
            $this->fecha_registro = $row['fecha_registro'];
            $this->ultimo_acceso = $row['ultimo_acceso'];
            $this->activo = $row['activo'];
            return true;
        }
        
        return false;
    }
    
    /**
     * Verificar email con token
     */
    public function verifyEmail($token) {
        $query = "UPDATE " . $this->table_name . "
                  SET email_verificado = TRUE, token_verificacion = NULL
                  WHERE token_verificacion = :token";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":token", $token);
        
        return $stmt->execute() && $stmt->rowCount() > 0;
    }
    
    /**
     * Actualizar último acceso
     */
    public function updateLastAccess() {
        $query = "UPDATE " . $this->table_name . "
                  SET ultimo_acceso = NOW()
                  WHERE id_usuario = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_usuario);
        
        return $stmt->execute();
    }
    
    /**
     * Actualizar información del usuario
     */
    public function update() {
        $query = "UPDATE " . $this->table_name . "
                  SET nombre = :nombre,
                      fecha_nacimiento = :fecha_nacimiento,
                      telefono = :telefono
                  WHERE id_usuario = :id";
        
        $stmt = $this->conn->prepare($query);
        
        // Sanitizar
        $this->nombre = htmlspecialchars(strip_tags($this->nombre));
        $this->telefono = htmlspecialchars(strip_tags($this->telefono));
        
        // Bind
        $stmt->bindParam(":nombre", $this->nombre);
        $stmt->bindParam(":fecha_nacimiento", $this->fecha_nacimiento);
        $stmt->bindParam(":telefono", $this->telefono);
        $stmt->bindParam(":id", $this->id_usuario);
        
        return $stmt->execute();
    }
    
    /**
     * Cambiar contraseña
     */
    public function changePassword($newPassword) {
        $query = "UPDATE " . $this->table_name . "
                  SET password = :password
                  WHERE id_usuario = :id";
        
        $stmt = $this->conn->prepare($query);
        
        $password_hash = password_hash($newPassword, PASSWORD_BCRYPT);
        
        $stmt->bindParam(":password", $password_hash);
        $stmt->bindParam(":id", $this->id_usuario);
        
        return $stmt->execute();
    }
    
    /**
     * Verificar si el email ya existe
     */
    public function emailExists() {
        $query = "SELECT id_usuario FROM " . $this->table_name . "
                  WHERE email = :email
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":email", $this->email);
        $stmt->execute();
        
        return $stmt->rowCount() > 0;
    }
    
    /**
     * Desactivar usuario (soft delete)
     */
    public function deactivate() {
        $query = "UPDATE " . $this->table_name . "
                  SET activo = FALSE
                  WHERE id_usuario = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_usuario);
        
        return $stmt->execute();
    }
    
    /**
     * Obtener datos públicos del usuario (sin contraseña)
     */
    public function getPublicData() {
        return [
            'id_usuario' => $this->id_usuario,
            'nombre' => $this->nombre,
            'email' => $this->email,
            'telefono' => $this->telefono,
            'fecha_nacimiento' => $this->fecha_nacimiento,
            'email_verificado' => $this->email_verificado,
            'fecha_registro' => $this->fecha_registro
        ];
    }
}
?>