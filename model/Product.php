<?php
// models/Product.php

class Product {
    
    private $conn;
    private $table_name = "productos";
    
    // Propiedades
    public $id_producto;
    public $id_usuario;
    public $id_categoria;
    public $nombre;
    public $marca;
    public $descripcion;
    public $presentacion;
    public $tamano;
    public $uso_principal;
    public $tipo_piel;
    public $ingredientes;
    public $sin_fragancia;
    public $libre_parabenos;
    public $libre_siliconas;
    public $libre_alcohol;
    public $modo_uso;
    public $frecuencia_uso;
    public $cantidad_sugerida;
    public $subcategoria;
    public $etiquetas;
    public $fecha_alta;
    public $activo;
    public $imagen_url;
    public $codigo_barras;
    public $precio;
    public $pais_origen;
    public $fecha_caducidad;
    public $compatibilidad;
    public $contraindicaciones;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    /**
     * Crear nuevo producto
     */
    public function create() {
        $query = "INSERT INTO " . $this->table_name . "
                  SET id_usuario = :user_id,
                      id_categoria = :categoria_id,
                      nombre = :nombre,
                      marca = :marca,
                      descripcion = :descripcion,
                      presentacion = :presentacion,
                      tamano = :tamano,
                      uso_principal = :uso_principal,
                      tipo_piel = :tipo_piel,
                      ingredientes = :ingredientes,
                      sin_fragancia = :sin_fragancia,
                      libre_parabenos = :libre_parabenos,
                      libre_siliconas = :libre_siliconas,
                      libre_alcohol = :libre_alcohol,
                      modo_uso = :modo_uso,
                      frecuencia_uso = :frecuencia_uso,
                      cantidad_sugerida = :cantidad_sugerida,
                      precio = :precio,
                      codigo_barras = :codigo_barras,
                      imagen_url = :imagen_url";
        
        $stmt = $this->conn->prepare($query);
        
        // Sanitizar strings
        $this->nombre = htmlspecialchars(strip_tags($this->nombre));
        $this->marca = htmlspecialchars(strip_tags($this->marca));
        $this->descripcion = htmlspecialchars(strip_tags($this->descripcion));
        
        // Bind
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->bindParam(":categoria_id", $this->id_categoria);
        $stmt->bindParam(":nombre", $this->nombre);
        $stmt->bindParam(":marca", $this->marca);
        $stmt->bindParam(":descripcion", $this->descripcion);
        $stmt->bindParam(":presentacion", $this->presentacion);
        $stmt->bindParam(":tamano", $this->tamano);
        $stmt->bindParam(":uso_principal", $this->uso_principal);
        $stmt->bindParam(":tipo_piel", $this->tipo_piel);
        $stmt->bindParam(":ingredientes", $this->ingredientes);
        $stmt->bindParam(":sin_fragancia", $this->sin_fragancia);
        $stmt->bindParam(":libre_parabenos", $this->libre_parabenos);
        $stmt->bindParam(":libre_siliconas", $this->libre_siliconas);
        $stmt->bindParam(":libre_alcohol", $this->libre_alcohol);
        $stmt->bindParam(":modo_uso", $this->modo_uso);
        $stmt->bindParam(":frecuencia_uso", $this->frecuencia_uso);
        $stmt->bindParam(":cantidad_sugerida", $this->cantidad_sugerida);
        $stmt->bindParam(":precio", $this->precio);
        $stmt->bindParam(":codigo_barras", $this->codigo_barras);
        $stmt->bindParam(":imagen_url", $this->imagen_url);
        
        if ($stmt->execute()) {
            $this->id_producto = $this->conn->lastInsertId();
            return true;
        }
        
        return false;
    }
    
    /**
     * Obtener todos los productos de un usuario
     */
    public function getAllByUser() {
        $query = "SELECT * FROM " . $this->table_name . "
                  WHERE id_usuario = :user_id AND activo = TRUE
                  ORDER BY fecha_alta DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Obtener producto por ID
     */
    public function findById() {
        $query = "SELECT * FROM " . $this->table_name . "
                  WHERE id_producto = :id AND id_usuario = :user_id
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_producto);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($row) {
            $this->nombre = $row['nombre'];
            $this->marca = $row['marca'];
            $this->descripcion = $row['descripcion'];
            $this->tipo_piel = $row['tipo_piel'];
            $this->uso_principal = $row['uso_principal'];
            $this->precio = $row['precio'];
            // ... asignar otras propiedades según necesites
            return true;
        }
        
        return false;
    }
    
    /**
     * Obtener productos por tipo de piel (para recomendaciones)
     */
    public function getByTipoPiel($tipoPiel) {
        $query = "SELECT * FROM " . $this->table_name . "
                  WHERE tipo_piel = :tipo_piel 
                  AND id_usuario = :user_id 
                  AND activo = TRUE
                  ORDER BY fecha_alta DESC
                  LIMIT 10";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":tipo_piel", $tipoPiel);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Actualizar producto
     */
    public function update() {
        $query = "UPDATE " . $this->table_name . "
                  SET nombre = :nombre,
                      marca = :marca,
                      descripcion = :descripcion,
                      tipo_piel = :tipo_piel,
                      uso_principal = :uso_principal,
                      presentacion = :presentacion,
                      tamano = :tamano,
                      ingredientes = :ingredientes,
                      modo_uso = :modo_uso,
                      frecuencia_uso = :frecuencia_uso,
                      id_categoria = :categoria_id,
                      precio = :precio
                  WHERE id_producto = :id 
                  AND id_usuario = :user_id";
        
        $stmt = $this->conn->prepare($query);
        
        // Sanitizar
        $this->nombre = htmlspecialchars(strip_tags($this->nombre));
        $this->marca = htmlspecialchars(strip_tags($this->marca));
        
        // Bind
        $stmt->bindParam(":nombre", $this->nombre);
        $stmt->bindParam(":marca", $this->marca);
        $stmt->bindParam(":descripcion", $this->descripcion);
        $stmt->bindParam(":tipo_piel", $this->tipo_piel);
        $stmt->bindParam(":uso_principal", $this->uso_principal);
        $stmt->bindParam(":presentacion", $this->presentacion);
        $stmt->bindParam(":tamano", $this->tamano);
        $stmt->bindParam(":ingredientes", $this->ingredientes);
        $stmt->bindParam(":modo_uso", $this->modo_uso);
        $stmt->bindParam(":frecuencia_uso", $this->frecuencia_uso);
        $stmt->bindParam(":categoria_id", $this->id_categoria);
        $stmt->bindParam(":precio", $this->precio);
        $stmt->bindParam(":id", $this->id_producto);
        $stmt->bindParam(":user_id", $this->id_usuario);
        
        return $stmt->execute();
    }
    
    /**
     * Eliminar producto (soft delete)
     */
    public function delete() {
        $query = "UPDATE " . $this->table_name . "
                  SET activo = FALSE
                  WHERE id_producto = :id 
                  AND id_usuario = :user_id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id_producto);
        $stmt->bindParam(":user_id", $this->id_usuario);
        
        return $stmt->execute();
    }
    
    /**
     * Buscar productos por nombre o marca
     */
    public function search($searchTerm) {
        $query = "SELECT * FROM " . $this->table_name . "
                  WHERE (nombre LIKE :search OR marca LIKE :search)
                  AND id_usuario = :user_id
                  AND activo = TRUE
                  ORDER BY nombre ASC";
        
        $stmt = $this->conn->prepare($query);
        
        $searchTerm = "%{$searchTerm}%";
        $stmt->bindParam(":search", $searchTerm);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Obtener productos por categoría
     */
    public function getByCategory($categoriaId) {
        $query = "SELECT * FROM " . $this->table_name . "
                  WHERE id_categoria = :categoria_id
                  AND id_usuario = :user_id
                  AND activo = TRUE
                  ORDER BY nombre ASC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":categoria_id", $categoriaId);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        return $stmt;
    }
    
    /**
     * Contar productos del usuario
     */
    public function countUserProducts() {
        $query = "SELECT COUNT(*) as total FROM " . $this->table_name . "
                  WHERE id_usuario = :user_id AND activo = TRUE";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":user_id", $this->id_usuario);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'];
    }
}
?>