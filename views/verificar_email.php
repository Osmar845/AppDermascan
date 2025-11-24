<?php
header("Content-Type: text/html; charset=utf-8");

$token = $_GET['token'] ?? null;

require_once __DIR__ . '/../controller/AuthController.php';
$controller = new AuthController();

if (!$token) {
    $estado = "error";
    $mensaje = "No se proporcionó un token válido.";
} else {
    $resultado = $controller->validarTokenInterno($token);

    if ($resultado === true) {
        $estado = "ok";
        $mensaje = "¡Tu correo ha sido verificado exitosamente!";
    } else {
        $estado = "error";
        $mensaje = "El enlace es inválido o ha expirado.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Verificando cuenta - DERMASCAN</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<style>

    body {
        margin: 0;
        padding: 0;
        background: #f4f4f4;
        font-family: 'Segoe UI', Tahoma, Geneva, sans-serif;
    }

    .container {
        max-width: 450px;
        margin: 60px auto;
        text-align: center;
        background: white;
        padding: 40px 30px;
        border-radius: 18px;
        box-shadow: 0 5px 18px rgba(0,0,0,0.12);
    }

    .header {
        background: linear-gradient(135deg, #B5D2C0, #40E0D0);
        padding: 25px;
        border-radius: 12px;
        color: white;
        margin-bottom: 25px;
    }

    .header h1 {
        margin: 0;
        font-size: 26px;
        font-weight: 600;
    }

    .status-icon {
        font-size: 65px;
        margin: 20px 0 10px;
    }

    .success {
        color: #40E0D0;
    }

    .error {
        color: #ff6b6b;
    }

    .message {
        font-size: 18px;
        color: #444;
        margin-top: 15px;
        font-weight: bold;
    }

    .sub-msg {
        margin-top: 15px;
        font-size: 14px;
        color: #777;
    }

    .button {
        display: inline-block;
        margin-top: 30px;
        padding: 12px 28px;
        font-size: 15px;
        background: #CAA847;
        color: white;
        border-radius: 8px;
        text-decoration: none;
        transition: 0.25s ease;
        font-weight: bold;
    }

    .button:hover {
        background: #b19336;
        transform: translateY(-2px);
        box-shadow: 0 4px 6px rgba(202,168,71,0.3);
    }

</style>
</head>
<body>

<div class="container">

    <div class="header">
        <h1>DERMASCAN</h1>
    </div>

    <?php if ($estado === "ok"): ?>
        <div class="status-icon success">✔</div>
        <div class="message"><?= $mensaje ?></div>
        <div class="sub-msg">Ya puedes cerrar esta ventana y regresar a la app.</div>

    <?php else: ?>
        <div class="status-icon error">✖</div>
        <div class="message"><?= $mensaje ?></div>
        <div class="sub-msg">Verifica que estés usando el enlace más reciente.</div>
    <?php endif; ?>

    <!-- <a href="https://app-dermascan.v2technoconsulting.com" class="button">Ir al sitio</a> -->

</div>

</body>
</html>