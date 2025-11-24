<?php
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class SugerenciasController {

    public function enviar() {
        $data = json_decode(file_get_contents("php://input"), true);

        if (!$data || !isset($data["idea"])) {
            echo json_encode([
                "success" => false,
                "message" => "La idea es requerida"
            ]);
            return;
        }

        $idea = $data["idea"];

        // 📩 Correo destino para sugerencias
        $correoDestino = $_ENV['MAIL_TO_IDEAS'] 
            ?? $_ENV['MAIL_FROM_ADDRESS'] 
            ?? 'ideas@tudominio.com';

        try {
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
            $mailer->setFrom($_ENV['MAIL_FROM_ADDRESS'], "App Dermascan");
            $mailer->addAddress($correoDestino);

            // Contenido
            $mailer->isHTML(true);
            $mailer->Subject = "💡 Nueva sugerencia de idea";
            $mailer->Body = "
                <h2>Nueva Sugerencia</h2>
                <p><strong>Idea enviada:</strong></p>
                <p>{$idea}</p>
                <br><small>Enviado desde la app Dermascan</small>
            ";

            $mailer->send();

            echo json_encode([
                "success" => true,
                "message" => "Idea enviada correctamente"
            ]);

        } catch (Exception $e) {
            echo json_encode([
                "success" => false,
                "message" => "Error al enviar correo: " . $mailer->ErrorInfo
            ]);
        }
    }
}
?>