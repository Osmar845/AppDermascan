<?php
// models/Category.php

class Category {
    
    private $conn;
    private $table_name = "categorias";
    
    // Propiedades
    public $id_categoria;
    public $id_usuario;
    public $nombre;
    public $fecha_creacion;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    /**
     * Crear nueva categoría
     */
    public function create() {
        $query = "INSERT INTO " . $this->table_name . "
                  SET id_usuario = :user_id,
                      nombre = :nombre";
        
        $stmt = $this->conn->prepare($query);
        
        // Sanitizar
        $this->nombre = htmlspecialchars(strip_tags($this->nombre));
        
        // Bind
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->bindParam(":nombre", $this->nombre);
        
        if ($stmt->execute()) {
            $this->id_categoria = $this->conn->lastInsertId();
            return true;
        }
        
        return false;
    }
    
    /**
     * Obtener todas las categorías de un usuario
     */
    public function getAllByUser() {
        $query = "SELECT c.*, COUNT(p.id_producto) as total_productos
                  FROM " . $this->table_name . " c
                  LEFT JOIN productos p ON c.id_categoria = p.id_categoria AND p.activo = TRUE
                  WHERE c.id_usuario = :user_id
                  GROUP BY c.id_categoria
                  ORDER BY c.nombre ASC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Obtener categoría por ID
     */
    public function findById() {
        $query = "SELECT * FROM " . $this->table_name . "
                  WHERE id_categoria = :id AND id_usuario = :user_id
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_categoria);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($row) {
            $this->nombre = $row['nombre'];
            $this->fecha_creacion = $row['fecha_creacion'];
            return true;
        }
        
        return false;
    }
    
    /**
     * Actualizar categoría
     */
    public function update() {
        $query = "UPDATE " . $this->table_name . "
                  SET nombre = :nombre
                  WHERE id_categoria = :id AND id_usuario = :user_id";
        
        $stmt = $this->conn->prepare($query);
        
        // Sanitizar
        $this->nombre = htmlspecialchars(strip_tags($this->nombre));
        
        // Bind
        $stmt->bindParam(":nombre", $this->nombre);
        $stmt->bindParam(":id", $this->id_categoria);
        $stmt->bindParam(":user_id", $this->id_usuario);
        
        return $stmt->execute();
    }
    
    /**
     * Eliminar categoría
     */
    public function delete() {
        // Primero, desasociar productos de esta categoría
        $updateQuery = "UPDATE productos 
                       SET id_categoria = NULL 
                       WHERE id_categoria = :id";
        $updateStmt = $this->conn->prepare($updateQuery);
        $updateStmt->bindParam(":id", $this->id_categoria);
        $updateStmt->execute();
        
        // Luego eliminar la categoría
        $query = "DELETE FROM " . $this->table_name . "
                  WHERE id_categoria = :id AND id_usuario = :user_id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_categoria);
        $stmt->bindParam(":user_id", $this->id_usuario);
        
        return $stmt->execute();
    }
    
    /**
     * Verificar si el nombre de categoría ya existe para el usuario
     */
    public function nameExists() {
        $query = "SELECT id_categoria FROM " . $this->table_name . "
                  WHERE nombre = :nombre AND id_usuario = :user_id
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":nombre", $this->nombre);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        return $stmt->rowCount() > 0;
    }
    
    /**
     * Contar productos en una categoría
     */
    public function countProducts() {
        $query = "SELECT COUNT(*) as total 
                  FROM productos 
                  WHERE id_categoria = :id AND activo = TRUE";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_categoria);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'];
    }
}
?>