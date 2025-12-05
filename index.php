<?php
// ============================================
// CONFIGURACIÓN INICIAL
// ============================================
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error_log.txt');

// Headers CORS y JSON (ANTES de cualquier salida)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

// ✅ DETECTAR EL MÉTODO HTTP REAL
$method = $_SERVER['REQUEST_METHOD'];

// ✅ VERIFICAR SI HAY BODY EN UN REQUEST GET (indica que era POST)
if ($method === 'GET') {
    $body = file_get_contents('php://input');
    if (!empty($body)) {
        error_log("⚠️ REQUEST GET con body detectado - Probablemente era POST");
        error_log("⚠️ Body size: " . strlen($body) . " bytes");
        
        // Intentar detectar si tiene estructura JSON
        $decoded = json_decode($body, true);
        if ($decoded !== null && isset($decoded['TipoPiel'])) {
            error_log("⚠️ Body contiene datos de análisis - FORZANDO MÉTODO A POST");
            $method = 'POST';
            $_SERVER['REQUEST_METHOD'] = 'POST';
        }
    }
}

error_log("📍 Método HTTP final determinado: $method");

// ✅ MANEJAR PREFLIGHT DE FORMA MÁS ESPECÍFICA
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    // Log para debug
    error_log("OPTIONS request recibido para: " . $_SERVER['REQUEST_URI']);
    
    // Responder con 200 OK
    http_response_code(200);
    
    // Headers adicionales para CORS
    header("Access-Control-Max-Age: 86400"); // Cache por 24 horas
    
    // Terminar sin enviar cuerpo
    exit(0);
}

// ============================================
// CARGAR DEPENDENCIAS
// ============================================
require_once __DIR__ . '/controller/AuthController.php';
require_once __DIR__ . '/controller/UserController.php';
require_once __DIR__ . '/controller/ProductController.php';
require_once __DIR__ . '/controller/CategoryController.php';
require_once __DIR__ . '/controller/AnalysisController.php';
require_once __DIR__ . '/controller/CreditController.php';
require_once __DIR__ . '/controller/SoporteController.php';
require_once __DIR__ . '/controller/SugerenciasController.php';
require_once __DIR__ . '/utils/Response.php';

// ============================================
// OBTENER RUTA Y MÉTODO
// ============================================

// Obtener la URI completa
$requestUri = $_SERVER['REQUEST_URI'];

// Quitar query string si existe
$path = strtok($requestUri, '?');

// Remover slashes del inicio y final
$path = trim($path, '/');

// Obtener método HTTP
$method = $_SERVER['REQUEST_METHOD'];

// Log detallado
error_log("===========================================");
error_log("REQUEST_METHOD: " . $method);
error_log("REQUEST_URI: " . $_SERVER['REQUEST_URI']);
error_log("Cleaned Path: " . $path);
error_log("===========================================");

// ============================================
// ENRUTAMIENTO
// ============================================
try {
    // Log antes de entrar al switch
    error_log("Procesando ruta: $path");
    
    switch ($path) {
        
        // ========== AUTENTICACIÓN ==========
        case 'auth/register':
            if ($method === 'POST') {
                $controller = new AuthController();
                $controller->register();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;
            
        case 'auth/login':
            if ($method === 'POST') {
                $controller = new AuthController();
                $controller->login();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;
            
        case 'auth/verify-email':
            if ($method === 'GET') {
                $controller = new AuthController();
                $controller->verificarEmail();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;

        case 'auth/verificar':
            if ($method === 'GET') {
                include __DIR__ . '/views/verificar_email.php';
            } else {
                Response::error('Método no permitido', null, 405);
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

        // ========== PRODUCTOS EXTERNOS ==========
        case 'productos-externos':
            $controller = new AnalysisController();
            if ($method === 'GET') {
                $controller->listarProductosExternos();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;
        
        // ========== CATEGORÍAS ==========
        case 'categorias':
            $controller = new CategoryController();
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
            
        case (preg_match('/^categorias\/(\d+)$/', $path, $matches) ? true : false):
            $categoriaId = $matches[1];
            $controller = new CategoryController();
            switch ($method) {
                case 'GET':
                    $controller->obtener($categoriaId);
                    break;
                case 'PUT':
                    $controller->actualizar($categoriaId);
                    break;
                case 'DELETE':
                    $controller->eliminar($categoriaId);
                    break;
                default:
                    Response::error('Método no permitido', null, 405);
            }
            break;
        
        // ========== USUARIO/PERFIL ==========
        case 'usuario/perfil':
            $controller = new UserController();
            switch ($method) {
                case 'GET':
                    $controller->obtenerPerfil();
                    break;
                case 'PUT':
                    $controller->actualizarPerfil();
                    break;
                default:
                    Response::error('Método no permitido', null, 405);
            }
            break;
            
        case 'usuario/cambiar-password':
            $controller = new UserController();
            if ($method === 'POST') {
                $controller->cambiarPassword();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;
            
        case 'usuario/estadisticas':
            $controller = new UserController();
            if ($method === 'GET') {
                $controller->obtenerEstadisticas();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;
            
        case 'usuario/eliminar':
            $controller = new UserController();
            if ($method === 'DELETE') {
                $controller->eliminarCuenta();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;
        
        // ========== ANÁLISIS ==========
        case 'analisis':
            error_log("===========================================");
            error_log("📍 ENTRANDO A CASE 'analisis'");
            error_log("📍 Método HTTP: $method");
            error_log("📍 Path completo: $path");
            error_log("📍 REQUEST_URI: " . $_SERVER['REQUEST_URI']);
            
            // Log de headers
            $headers = getallheaders();
            error_log("📋 Headers: " . json_encode($headers));
            
            // Log del body (solo primeros 500 caracteres para no saturar el log)
            $body = file_get_contents('php://input');
            error_log("📦 Body size: " . strlen($body) . " bytes");
            error_log("📦 Body preview: " . substr($body, 0, 500));
            
            $controller = new AnalysisController();
            switch ($method) {
                case 'GET':
                    error_log("✅ Ejecutando listarHistorial()");
                    $controller->listarHistorial();
                    break;
                case 'POST':
                    error_log("✅ Ejecutando guardar()");
                    $controller->guardar();
                    break;
                default:
                    error_log("❌ Método no permitido en /analisis: $method");
                    Response::error('Método no permitido', null, 405);
            }
            error_log("===========================================");
            break;
            
        case (preg_match('/^analisis\/(\d+)$/', $path, $matches) ? true : false):
            $analysisId = $matches[1];
            $controller = new AnalysisController();
            if ($method === 'GET') {
                $controller->obtener($analysisId);
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;
            
        case (preg_match('/^analisis\/(\d+)\/productos$/', $path, $matches) ? true : false):
            $analysisId = $matches[1];
            $controller = new AnalysisController();
            if ($method === 'GET') {
                $controller->obtenerProductosRecomendados($analysisId);
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;

        case (preg_match('/^analisis\/(\d+)\/productos-externos$/', $path, $matches) ? true : false):
            $analysisId = $matches[1];
            $controller = new AnalysisController();
            if ($method === 'GET') {
                $controller->obtenerProductosExternosRecomendados($analysisId);
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;

        // ========== CRÉDITOS Y PAGOS ==========
        case 'creditos':
            $controller = new CreditController();
            switch ($method) {
                case 'GET':
                    $controller->obtenerCreditos();
                    break;
                case 'POST':
                    $controller->agregarCreditos();
                    break;
                default:
                    Response::error('Método no permitido', null, 405);
            }
            break;
        case 'creditos/historial':
            $controller = new CreditController();
            if ($method === 'GET') {
                $controller->obtenerHistorial();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;
        case 'creditos/planes':
            $controller = new CreditController();
            if ($method === 'GET') {
                $controller->obtenerPlanes();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;
        case 'creditos/historial-transacciones':
            $controller = new CreditController();
            if ($method === 'GET') {
                $controller->obtenerHistorialTransacciones();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;
        
        // Creditos unificados
        case 'creditos/verificar':
            $controller = new CreditController();
            if ($method === 'POST') {
                $controller->verificarCreditos();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;

        case 'creditos/consumir':
            $controller = new CreditController();
            if ($method === 'POST') {
                $controller->consumirCreditos();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;

        case 'creditos/costos-servicios':
            $controller = new CreditController();
            if ($method === 'GET') {
                $controller->obtenerCostosServicios();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break; 

        // Ruta legacy (deprecada)
        case 'creditos/cambiar-plan':
            $controller = new CreditController();
            if ($method === 'POST') {
                $controller->cambiarPlan();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;

        case 'creditos/crear-checkout':
            (new CreditController())->crearCheckoutSession();
            break;

        case 'creditos/stripe-webhook':
            (new CreditController())->stripeWebhook();
            break;

        case 'webhook/stripe':
            $controller = new CreditController();
            if ($method === 'POST') {
                $controller->stripeWebhook();
            } else {
                http_response_code(405);
                echo "Método no permitido";
            }
            break;

        case 'pago-exitoso':
            header("Location: /pago-exitoso.html");
            exit();

        case 'pago-cancelado':
            header("Location: /pago-cancelado.html");
            exit();

        // ========== SOPORTE TÉCNICO ==========
        case 'soporte/enviar':
            if ($method === 'POST') {
                $controller = new SoporteController();
                $controller->enviar();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;

        // ============ SUGERENCIAS ============
        case 'sugerencias/enviar':
            if ($method === 'POST') {
                $controller = new SugerenciasController();
                $controller->enviar();
            } else {
                Response::error('Método no permitido', null, 405);
            }
            break;

        // ========== RUTA RAÍZ (INFO DE LA API) ==========
        case '':
        case 'index.php':
            Response::success('API Dermascan funcionando', [
                'version' => '1.0.0',
                'timestamp' => date('Y-m-d H:i:s'),
                'endpoints' => [
                    'auth' => ['POST /auth/register', 'POST /auth/login'],
                    'productos' => ['GET /productos', 'POST /productos'],
                    'categorias' => ['GET /categorias', 'POST /categorias'],
                    'analisis' => ['GET /analisis', 'POST /analisis'],
                    'usuario' => ['GET /usuario/perfil', 'PUT /usuario/perfil']
                ]
            ]);
            break;
        
        // ========== RUTA NO ENCONTRADA ==========
        default:
            error_log("❌ Ruta no encontrada: $path");
            Response::notFound("Endpoint no encontrado: /$path");
    }
    
} catch (Exception $e) {
    error_log("❌ Error en API: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    Response::serverError('Error interno del servidor');
}
?>