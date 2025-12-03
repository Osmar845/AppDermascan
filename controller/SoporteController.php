<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../utils/Response.php'; // ✅ IMPORTANTE: Importar Response

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class SoporteController {

    public function enviar() {
        try {
            $data = json_decode(file_get_contents("php://input"), true);

            // ✅ Validación mejorada
            if (!$data) {
                error_log("❌ SOPORTE: JSON inválido o vacío");
                Response::error('Datos inválidos o vacíos', null, 400);
                return;
            }

            // Log de datos recibidos
            error_log("📥 SOPORTE: Datos recibidos - " . json_encode($data));

            if (!isset($data["nombre"]) || !isset($data["email"]) || !isset($data["mensaje"])) {
                error_log("❌ SOPORTE: Datos incompletos");
                Response::error('Datos incompletos. Se requiere: nombre, email y mensaje', null, 400);
                return;
            }

            $nombre = trim($data["nombre"]);
            $email = trim($data["email"]);
            $mensaje = trim($data["mensaje"]);

            // Validaciones básicas
            if (empty($nombre) || empty($email) || empty($mensaje)) {
                Response::error('Todos los campos son requeridos', null, 400);
                return;
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                Response::error('Email inválido', null, 400);
                return;
            }

            // 📩 Correo destino (tu correo de soporte)
            $correoDestino = $_ENV['MAIL_TO_SUPPORT'] ?? $_ENV['MAIL_FROM_ADDRESS'] ?? 'soporte@tudominio.com';

            error_log("📧 SOPORTE: Preparando envío a $correoDestino");

            $mailer = new PHPMailer(true);

            // ========= SMTP CONFIG ==========
            $mailer->isSMTP();
            $mailer->Host       = $_ENV['MAIL_HOST'];
            $mailer->SMTPAuth   = true;
            $mailer->Username   = $_ENV['MAIL_USERNAME'];
            $mailer->Password   = $_ENV['MAIL_PASSWORD'];

            // Encriptación
            $encryption = $_ENV['MAIL_ENCRYPTION'] ?? 'tls';
            $mailer->SMTPSecure = $encryption === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;

            $mailer->Port       = $_ENV['MAIL_PORT'] ?? 587;

            // Codificación
            $mailer->CharSet = 'UTF-8';
            $mailer->Encoding = 'base64';

            // ========= REMITENTE Y DESTINO ==========
            $mailer->setFrom($_ENV['MAIL_FROM_ADDRESS'], "Sistema de Soporte - Dermascan");
            $mailer->addReplyTo($email, $nombre);  // para que puedas responder al usuario
            $mailer->addAddress($correoDestino);

            // ========= CONTENIDO HTML ==========
            $mailer->isHTML(true);
            $mailer->Subject = "📨 Nuevo mensaje de soporte - Dermascan";

            $mailer->Body = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                    <h2 style='color: #2C3E36; border-bottom: 3px solid #C9A35B; padding-bottom: 10px;'>
                        Nuevo Ticket de Soporte
                    </h2>
                    <div style='background: #f5f5f5; padding: 20px; border-radius: 5px; margin: 20px 0;'>
                        <p><strong>Nombre:</strong> {$nombre}</p>
                        <p><strong>Email:</strong> {$email}</p>
                        <p><strong>Fecha:</strong> " . date('d/m/Y H:i:s') . "</p>
                    </div>
                    <div style='background: white; padding: 20px; border-left: 4px solid #C9A35B; margin: 20px 0;'>
                        <p><strong>Mensaje:</strong></p>
                        <p>" . nl2br(htmlspecialchars($mensaje)) . "</p>
                    </div>
                    <br>
                    <small style='color: #888;'>Enviado desde la app Dermascan</small>
                </div>
            ";

            // ENVIAR
            $mailer->send();

            error_log("✅ SOPORTE: Correo enviado exitosamente");

            // ✅ USAR Response::success EN LUGAR DE echo
            Response::success('Tu mensaje ha sido enviado correctamente. Te responderemos pronto.', [
                'enviado' => true,
                'timestamp' => date('Y-m-d H:i:s')
            ]);

        } catch (Exception $e) {
            error_log("❌ SOPORTE: Error al enviar correo - " . $e->getMessage());
            error_log("❌ Stack trace: " . $e->getTraceAsString());
            
            // ✅ USAR Response::error EN LUGAR DE echo
            Response::serverError('Error al enviar el mensaje de soporte. Por favor, intenta nuevamente.');
        }
    }
}
?>