<?php
ini_set('display_errors', 0);
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../utils/Response.php'; // ✅ IMPORTANTE: Importar Response

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class SugerenciasController {

    public function enviar() {
        try {
            $data = json_decode(file_get_contents("php://input"), true);

            // ✅ Validación mejorada
            if (!$data) {
                error_log("❌ SUGERENCIAS: JSON inválido o vacío");
                Response::error('Datos inválidos o vacíos', null, 400);
                return;
            }

            // Log de datos recibidos
            error_log("📥 SUGERENCIAS: Datos recibidos - " . json_encode($data));

            if (!isset($data["idea"])) {
                error_log("❌ SUGERENCIAS: Campo 'idea' faltante");
                Response::error('La idea es requerida', null, 400);
                return;
            }

            $idea = trim($data["idea"]);

            if (empty($idea)) {
                Response::error('La idea no puede estar vacía', null, 400);
                return;
            }

            // 📩 Correo destino para sugerencias
            $correoDestino = $_ENV['MAIL_TO_IDEAS'] 
                ?? $_ENV['MAIL_FROM_ADDRESS'] 
                ?? 'ideas@tudominio.com';

            error_log("📧 SUGERENCIAS: Preparando envío a $correoDestino");

            $mailer = new PHPMailer(true);

            // SMTP config
            $mailer->isSMTP();
            $mailer->Host       = $_ENV['MAIL_HOST'];
            $mailer->SMTPAuth   = true;
            $mailer->Username   = $_ENV['MAIL_USERNAME'];
            $mailer->Password   = $_ENV['MAIL_PASSWORD'];

            $encryption = $_ENV['MAIL_ENCRYPTION'] ?? 'tls';
            $mailer->SMTPSecure = $encryption === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;

            $mailer->Port       = $_ENV['MAIL_PORT'] ?? 587;

            $mailer->CharSet = 'UTF-8';
            $mailer->Encoding = 'base64';

            // Remitente y destino
            $mailer->setFrom($_ENV['MAIL_FROM_ADDRESS'], "Dermascan - Sugerencias");
            $mailer->addAddress($correoDestino);

            // Contenido
            $mailer->isHTML(true);
            $mailer->Subject = "💡 Nueva sugerencia de idea - Dermascan";
            
            $mailer->Body = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                    <h2 style='color: #2C3E36; border-bottom: 3px solid #C9A35B; padding-bottom: 10px;'>
                        💡 Nueva Sugerencia
                    </h2>
                    <div style='background: #f5f5f5; padding: 20px; border-radius: 5px; margin: 20px 0;'>
                        <p><strong>Fecha:</strong> " . date('d/m/Y H:i:s') . "</p>
                    </div>
                    <div style='background: white; padding: 20px; border-left: 4px solid #C9A35B; margin: 20px 0;'>
                        <p><strong>Idea sugerida:</strong></p>
                        <p>" . nl2br(htmlspecialchars($idea)) . "</p>
                    </div>
                    <br>
                    <small style='color: #888;'>Enviado desde la app Dermascan</small>
                </div>
            ";

            $mailer->send();

            error_log("✅ SUGERENCIAS: Correo enviado exitosamente");

            // ✅ USAR Response::success EN LUGAR DE echo
            Response::success('¡Gracias por tu sugerencia! La revisaremos pronto.', [
                'enviado' => true,
                'timestamp' => date('Y-m-d H:i:s')
            ]);

        } catch (Exception $e) {
            error_log("❌ SUGERENCIAS: Error al enviar correo - " . $e->getMessage());
            error_log("❌ Stack trace: " . $e->getTraceAsString());
            
            // ✅ USAR Response::error EN LUGAR DE echo
            Response::serverError('Error al enviar la sugerencia. Por favor, intenta nuevamente.');
        }
    }
}
?>