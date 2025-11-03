<?php
// models/Analysis.php

class Analysis {
    
    private $conn;
    private $table_name = "historial_analisis";
    
    // Propiedades
    public $id_historial;
    public $id_usuario;
    public $tipo_piel;
    public $tono_piel;
    public $imperfecciones;
    public $manchas;
    public $acne;
    public $fecha_analisis;
    public $imagen_base64;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    /**
     * Crear nuevo análisis
     */
    public function create() {
        $query = "INSERT INTO " . $this->table_name . "
                  SET id_usuario = :user_id,
                      tipo_piel = :tipo_piel,
                      tono_piel = :tono_piel,
                      imperfecciones = :imperfecciones,
                      manchas = :manchas,
                      acne = :acne,
                      imagen_base64 = :imagen";
        
        $stmt = $this->conn->prepare($query);
        
        // Sanitizar
        $this->tipo_piel = htmlspecialchars(strip_tags($this->tipo_piel));
        $this->tono_piel = htmlspecialchars(strip_tags($this->tono_piel));
        
        // Bind
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->bindParam(":tipo_piel", $this->tipo_piel);
        $stmt->bindParam(":tono_piel", $this->tono_piel);
        $stmt->bindParam(":imperfecciones", $this->imperfecciones);
        $stmt->bindParam(":manchas", $this->manchas);
        $stmt->bindParam(":acne", $this->acne);
        $stmt->bindParam(":imagen", $this->imagen_base64);
        
        if ($stmt->execute()) {
            $this->id_historial = $this->conn->lastInsertId();
            return true;
        }
        
        return false;
    }
    
    /**
     * Obtener todos los análisis de un usuario
     */
    public function getAllByUser() {
        $query = "SELECT id_historial, tipo_piel, tono_piel, imperfecciones, 
                         manchas, acne, fecha_analisis, imagen_base64
                  FROM " . $this->table_name . "
                  WHERE id_usuario = :user_id
                  ORDER BY fecha_analisis DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Obtener análisis por ID
     */
    public function findById() {
        $query = "SELECT * FROM " . $this->table_name . "
                  WHERE id_historial = :id AND id_usuario = :user_id
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_historial);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($row) {
            $this->tipo_piel = $row['tipo_piel'];
            $this->tono_piel = $row['tono_piel'];
            $this->imperfecciones = $row['imperfecciones'];
            $this->manchas = $row['manchas'];
            $this->acne = $row['acne'];
            $this->fecha_analisis = $row['fecha_analisis'];
            $this->imagen_base64 = $row['imagen_base64'];
            return true;
        }
        
        return false;
    }
    
    /**
     * Obtener últimos N análisis
     */
    public function getRecent($limit = 5) {
        $query = "SELECT id_historial, tipo_piel, tono_piel, fecha_analisis
                  FROM " . $this->table_name . "
                  WHERE id_usuario = :user_id
                  ORDER BY fecha_analisis DESC
                  LIMIT :limit";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->bindParam(":limit", $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Obtener productos recomendados de un análisis
     */
    public function getRecommendedProducts() {
        $query = "SELECT p.*, ap.orden, ap.razon_recomendacion
                  FROM productos p
                  INNER JOIN analisis_productos ap ON p.id_producto = ap.id_producto
                  WHERE ap.id_analisis = :analisis_id
                  ORDER BY ap.orden ASC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":analisis_id", $this->id_historial);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Guardar productos recomendados para un análisis
     */
    public function saveRecommendedProducts($productos) {
        $query = "INSERT INTO analisis_productos
                  (id_analisis, id_producto, orden, razon_recomendacion)
                  VALUES
                  (:analisis_id, :producto_id, :orden, :razon)";
        
        $stmt = $this->conn->prepare($query);
        
        $orden = 1;
        foreach ($productos as $producto) {
            $stmt->bindParam(":analisis_id", $this->id_historial);
            $stmt->bindParam(":producto_id", $producto['id_producto']);
            $stmt->bindParam(":orden", $orden);
            $razon = $producto['razon_recomendacion'] ?? 'Recomendado para tu tipo de piel';
            $stmt->bindParam(":razon", $razon);
            
            if (!$stmt->execute()) {
                return false;
            }
            
            $orden++;
        }
        
        return true;
    }
    
    /**
     * Contar análisis del usuario
     */
    public function countUserAnalysis() {
        $query = "SELECT COUNT(*) as total FROM " . $this->table_name . "
                  WHERE id_usuario = :user_id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'];
    }
    
    /**
     * Obtener estadísticas del usuario
     */
    public function getUserStats() {
        $query = "SELECT 
                    COUNT(*) as total_analisis,
                    tipo_piel,
                    COUNT(*) as frecuencia
                  FROM " . $this->table_name . "
                  WHERE id_usuario = :user_id
                  GROUP BY tipo_piel
                  ORDER BY frecuencia DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Eliminar análisis (hard delete - usa con precaución)
     */
    public function delete() {
        // Primero eliminar productos recomendados
        $queryProd = "DELETE FROM analisis_productos WHERE id_analisis = :id";
        $stmtProd = $this->conn->prepare($queryProd);
        $stmtProd->bindParam(":id", $this->id_historial);
        $stmtProd->execute();
        
        // Luego eliminar el análisis
        $query = "DELETE FROM " . $this->table_name . "
                  WHERE id_historial = :id AND id_usuario = :user_id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_historial);
        $stmt->bindParam(":user_id", $this->id_usuario);
        
        return $stmt->execute();
    }
    
    /**
     * Obtener análisis por rango de fechas
     */
    public function getByDateRange($fecha_inicio, $fecha_fin) {
        $query = "SELECT * FROM " . $this->table_name . "
                  WHERE id_usuario = :user_id
                  AND fecha_analisis BETWEEN :fecha_inicio AND :fecha_fin
                  ORDER BY fecha_analisis DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->bindParam(":fecha_inicio", $fecha_inicio);
        $stmt->bindParam(":fecha_fin", $fecha_fin);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Obtener tipo de piel más frecuente
     */
    public function getMostFrequentSkinType() {
        $query = "SELECT tipo_piel, COUNT(*) as frecuencia
                  FROM " . $this->table_name . "
                  WHERE id_usuario = :user_id
                  GROUP BY tipo_piel
                  ORDER BY frecuencia DESC
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row['tipo_piel'] : null;
    }
}
?>