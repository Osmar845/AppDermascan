<?php
class Response {
    
    public static function json($data, $statusCode = 200) {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    public static function success($message, $data = null, $statusCode = 200) {
        self::json([
            'success' => true,
            'message' => $message,
            'data' => $data
        ], $statusCode);
    }
    
    public static function error($message, $errors = null, $statusCode = 400) {
        self::json([
            'success' => false,
            'message' => $message,
            'errors' => $errors
        ], $statusCode);
    }
    
    public static function unauthorized($message = 'No autorizado') {
        self::error($message, null, 401);
    }
    
    public static function notFound($message = 'Recurso no encontrado') {
        self::error($message, null, 404);
    }
    
    public static function serverError($message = 'Error interno del servidor') {
        self::error($message, null, 500);
    }
}
?>