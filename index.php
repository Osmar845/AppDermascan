<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Manejar preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/controller/AuthController.php';
require_once __DIR__ . '/controller/ProductController.php';
require_once __DIR__ . '/controller/AnalysisController.php';
require_once __DIR__ . '/controller/CategoryController.php';
require_once __DIR__ . '/controller/CreditController.php';
require_once __DIR__ . '/controller/UserController.php';
require_once __DIR__ . '/utils/Response.php';

// Obtener la ruta solicitada
$requestUri = $_SERVER['REQUEST_URI'];
$scriptName = dirname($_SERVER['SCRIPT_NAME']);
$path = str_replace($scriptName, '', $requestUri);
$path = trim($path, '/');
$path = parse_url($path, PHP_URL_PATH);

$method = $_SERVER['REQUEST_METHOD'];

// Enrutamiento
try {
    switch ($path) {
        // ========== AUTENTICACIÓN ==========
        case 'auth/register':
            if ($method === 'POST') {
                $controller = new AuthController();
                $controller->register();
            }
            break;
            
        case 'auth/login':
            if ($method === 'POST') {
                $controller = new AuthController();
                $controller->login();
            }
            break;
            
        case 'auth/verify-email':
            if ($method === 'GET') {
                $controller = new AuthController();
                $controller->verificarEmail();
            }
            break;
        
        // ========== PRODUCTOS ==========
        case 'productos':
            $controller = new ProductController();
            switch ($method) {
                case 'GET':
                    $controller->listar();
                    break;
                case 'POST':
                    $controller->crear();
                    break;
                default:
                    Response::error('Método no permitido', null, 405);
            }
            break;
            
        case (preg_match('/^productos\/(\d+)$/', $path, $matches) ? true : false):
            $productId = $matches[1];
            $controller = new ProductController();
            switch ($method) {
                case 'GET':
                    $controller->obtener($productId);
                    break;
                case 'PUT':
                    $controller->actualizar($productId);
                    break;
                case 'DELETE':
                    $controller->eliminar($productId);
                    break;
                default:
                    Response::error('Método no permitido', null, 405);
            }
            break;
        
        // ========== ANÁLISIS ==========
        case 'analisis':
            $controller = new AnalysisController();
            switch ($method) {
                case 'GET':
                    $controller->listarHistorial();
                    break;
                case 'POST':
                    $controller->guardar();
                    break;
                default:
                    Response::error('Método no permitido', null, 405);
            }
            break;
            
        case (preg_match('/^analisis\/(\d+)$/', $path, $matches) ? true : false):
            $analysisId = $matches[1];
            $controller = new AnalysisController();
            if ($method === 'GET') {
                $controller->obtener($analysisId);
            }
            break;
            
        case (preg_match('/^analisis\/(\d+)\/productos$/', $path, $matches) ? true : false):
            $analysisId = $matches[1];
            $controller = new AnalysisController();
            if ($method === 'GET') {
                $controller->obtenerProductosRecomendados($analysisId);
            }
            break;
        
        // ========== CATEGORÍAS ==========
        case 'categorias':
            $controller = new ProductController();
            switch ($method) {
                case 'GET':
                    $controller->listarCategorias();
                    break;
                case 'POST':
                    $controller->crearCategoria();
                    break;
                default:
                    Response::error('Método no permitido', null, 405);
            }
            break;
        
        // ========== CRÉDITOS ==========
        case 'creditos':
            $controller = new AuthController();
            if ($method === 'GET') {
                $controller->obtenerCreditos();
            }
            break;
        
        // ========== RUTA NO ENCONTRADA ==========
        default:
            Response::notFound('Endpoint no encontrado');
    }
    
} catch (Exception $e) {
    error_log("Error en API: " . $e->getMessage());
    Response::serverError('Error interno del servidor: ' . $e->getMessage());
}
?>