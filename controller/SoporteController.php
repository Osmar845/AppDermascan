<?php
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class SoporteController {

    public function enviar() {
        $data = json_decode(file_get_contents("php://input"), true);

        if (!$data || !isset($data["nombre"]) || !isset($data["email"]) || !isset($data["mensaje"])) {
            echo json_encode([
                "success" => false,
                "message" => "Datos incompletos"
            ]);
            return;
        }

        $nombre = $data["nombre"];
        $email  = $data["email"];
        $mensaje = $data["mensaje"];

        // 📩 Correo destino (tu correo de soporte)
        $correoDestino = $_ENV['MAIL_TO_SUPPORT'] ?? $_ENV['MAIL_FROM_ADDRESS'] ?? 'soporte@tudominio.com';

        try {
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
            $mailer->setFrom($_ENV['MAIL_FROM_ADDRESS'], "Sistema de Soporte");
            $mailer->addReplyTo($email, $nombre);  // para que puedas responder al usuario
            $mailer->addAddress($correoDestino);

            // ========= CONTENIDO HTML ==========
            $mailer->isHTML(true);
            $mailer->Subject = "📨 Nuevo mensaje de soporte";

            $mailer->Body = "
                <h2>Nuevo Ticket de Soporte</h2>
                <p><strong>Nombre:</strong> {$nombre}</p>
                <p><strong>Email:</strong> {$email}</p>
                <p><strong>Mensaje:</strong><br>{$mensaje}</p>
                <br><small>Enviado desde la app Dermascan</small>
            ";

            // ENVIAR
            $mailer->send();

            echo json_encode([
                "success" => true,
                "message" => "Correo enviado correctamente"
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