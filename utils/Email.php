<?php
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class Email {
    
    private $mailer;
    private $fromEmail;
    private $fromName;
    
    public function __construct() {
        // Configurar PHPMailer con variables de entorno
        $this->mailer = new PHPMailer(true);
        
        $this->fromEmail = $_ENV['MAIL_FROM_ADDRESS'] ?? 'noreply@tudominio.com';
        $this->fromName = $_ENV['MAIL_FROM_NAME'] ?? 'Skin Analyzer App';
        
        try {
            // Configuración del servidor SMTP
            $this->mailer->isSMTP();
            $this->mailer->Host = $_ENV['MAIL_HOST'] ?? 'localhost';
            $this->mailer->SMTPAuth = true;
            $this->mailer->Username = $_ENV['MAIL_USERNAME'] ?? '';
            $this->mailer->Password = $_ENV['MAIL_PASSWORD'] ?? '';
            
            // Tipo de encriptación (ssl o tls)
            $encryption = $_ENV['MAIL_ENCRYPTION'] ?? 'tls';
            if ($encryption === 'ssl') {
                $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }
            
            $this->mailer->Port = $_ENV['MAIL_PORT'] ?? 587;
            
            // Configuración de codificación
            $this->mailer->CharSet = 'UTF-8';
            $this->mailer->Encoding = 'base64';
            
            // Remitente por defecto
            $this->mailer->setFrom($this->fromEmail, $this->fromName);
            
            // Habilitar debug solo en desarrollo
            if (($_ENV['APP_DEBUG'] ?? 'false') === 'true') {
                $this->mailer->SMTPDebug = SMTP::DEBUG_SERVER;
            } else {
                $this->mailer->SMTPDebug = SMTP::DEBUG_OFF;
            }
            
        } catch (Exception $e) {
            error_log("Error configurando PHPMailer: " . $e->getMessage());
            throw new Exception("Error en configuración de email");
        }
    }
    
    /**
     * Enviar email de verificación
     */
    public function enviarVerificacion($toEmail, $toName, $token) {
        $appUrl = $_ENV['APP_URL'] ?? 'https://app-dermascan.v2technoconsulting.com/';
        $verificationUrl = $appUrl . "auth/verify-email?token=" . $token;
        
        $subject = "Verifica tu cuenta - " . ($_ENV['APP_NAME'] ?? 'Skin Analyzer');
        
        $htmlMessage = $this->getVerificationTemplate($toName, $verificationUrl);
        
        return $this->send($toEmail, $toName, $subject, $htmlMessage);
    }
    
    /**
     * Enviar email de recuperación de contraseña
     */
    public function enviarRecuperacionPassword($toEmail, $toName, $token) {
        $appUrl = $_ENV['APP_URL'] ?? 'https://app-dermascan.v2technoconsulting.com/';
        $resetUrl = $appUrl . "auth/reset-password?token=" . $token;
        
        $subject = "Recuperación de contraseña - " . ($_ENV['APP_NAME'] ?? 'Skin Analyzer');
        
        $htmlMessage = $this->getPasswordResetTemplate($toName, $resetUrl);
        
        return $this->send($toEmail, $toName, $subject, $htmlMessage);
    }
    
    /**
     * Enviar email de bienvenida después de verificación
     */
    public function enviarBienvenida($toEmail, $toName) {
        $subject = "¡Bienvenido a " . ($_ENV['APP_NAME'] ?? 'Skin Analyzer') . "!";
        
        $htmlMessage = $this->getWelcomeTemplate($toName);
        
        return $this->send($toEmail, $toName, $subject, $htmlMessage);
    }
    
    /**
     * Método privado para enviar el email usando PHPMailer
     */
    private function send($toEmail, $toName, $subject, $htmlMessage) {
        try {
            // Limpiar destinatarios anteriores (por si se reutiliza el objeto)
            $this->mailer->clearAddresses();
            $this->mailer->clearAttachments();
            
            // Destinatario
            $this->mailer->addAddress($toEmail, $toName);
            
            // Configurar respuesta (opcional)
            $this->mailer->addReplyTo($this->fromEmail, $this->fromName);
            
            // Contenido
            $this->mailer->isHTML(true);
            $this->mailer->Subject = $subject;
            $this->mailer->Body = $htmlMessage;
            
            // Versión texto plano (alternativa)
            $this->mailer->AltBody = strip_tags($htmlMessage);
            
            // Enviar
            $result = $this->mailer->send();
            
            if ($result) {
                error_log("✅ Email enviado exitosamente a: " . $toEmail);
            }
            
            return $result;
            
        } catch (Exception $e) {
            error_log("❌ Error enviando email a {$toEmail}: " . $this->mailer->ErrorInfo);
            
            // En desarrollo, mostrar error; en producción, solo loguearlo
            if (($_ENV['APP_DEBUG'] ?? 'false') === 'true') {
                throw new Exception("Error enviando email: " . $this->mailer->ErrorInfo);
            }
            
            return false;
        }
    }
    
    /**
     * Template de verificación de email
     */
    private function getVerificationTemplate($name, $verificationUrl) {
        return "
        <!DOCTYPE html>
        <html lang='es'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <style>
                body { 
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
                    line-height: 1.6; 
                    color: #333; 
                    margin: 0;
                    padding: 0;
                    background-color: #f4f4f4;
                }
                .container { 
                    max-width: 600px; 
                    margin: 20px auto; 
                    background: white;
                    border-radius: 10px;
                    overflow: hidden;
                    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                }
                .header { 
                    background: linear-gradient(135deg, #B5D2C0 0%, #40E0D0 100%); 
                    color: white; 
                    padding: 40px 30px; 
                    text-align: center;
                }
                .header h1 {
                    margin: 0;
                    font-size: 28px;
                    font-weight: 600;
                }
                .content { 
                    padding: 40px 30px;
                    background: #ffffff;
                }
                .content p {
                    margin: 15px 0;
                    color: #555;
                }
                .button-container {
                    text-align: center;
                    margin: 30px 0;
                }
                .button { 
                    display: inline-block; 
                    padding: 15px 40px; 
                    background: #CAA847; 
                    color: white !important; 
                    text-decoration: none; 
                    border-radius: 8px; 
                    font-weight: bold;
                    font-size: 16px;
                    box-shadow: 0 4px 6px rgba(202, 168, 71, 0.3);
                    transition: all 0.3s ease;
                }
                .button:hover {
                    background: #B59738;
                    transform: translateY(-2px);
                    box-shadow: 0 6px 8px rgba(202, 168, 71, 0.4);
                }
                .url-box {
                    background: #f8f9fa;
                    padding: 15px;
                    border-radius: 5px;
                    border-left: 4px solid #CAA847;
                    margin: 20px 0;
                    word-break: break-all;
                    font-size: 12px;
                    color: #666;
                }
                .footer { 
                    text-align: center; 
                    padding: 20px 30px;
                    background: #f8f9fa;
                    color: #999; 
                    font-size: 12px;
                    border-top: 1px solid #e0e0e0;
                }
                .divider {
                    height: 1px;
                    background: linear-gradient(to right, transparent, #ddd, transparent);
                    margin: 25px 0;
                }
                .highlight {
                    color: #CAA847;
                    font-weight: bold;
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>✨ ¡Bienvenido a Skin Analyzer!</h1>
                </div>
                <div class='content'>
                    <p>Hola <strong>{$name}</strong>,</p>
                    
                    <p>¡Nos encanta tenerte con nosotros! 🎉</p>
                    
                    <p>Para comenzar a disfrutar de todas las funcionalidades de <span class='highlight'>Skin Analyzer</span>, 
                    necesitamos verificar tu dirección de correo electrónico.</p>
                    
                    <div class='divider'></div>
                    
                    <p style='text-align: center;'>Haz clic en el botón de abajo para activar tu cuenta:</p>
                    
                    <div class='button-container'>
                        <a href='{$verificationUrl}' class='button'>✅ Verificar mi cuenta</a>
                    </div>
                    
                    <div class='divider'></div>
                    
                    <p><small>Si el botón no funciona, copia y pega este enlace en tu navegador:</small></p>
                    <div class='url-box'>{$verificationUrl}</div>
                    
                    <p style='margin-top: 30px;'><strong>⏰ Este enlace expirará en 24 horas.</strong></p>
                    
                    <p style='color: #999; font-size: 13px; margin-top: 30px;'>
                        Si no creaste esta cuenta, simplemente ignora este correo.
                    </p>
                </div>
                <div class='footer'>
                    <p>© 2025 <strong>Skin Analyzer</strong>. Todos los derechos reservados.</p>
                    <p>Este es un correo automático, por favor no respondas a este mensaje.</p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
    
    /**
     * Template de recuperación de contraseña
     */
    private function getPasswordResetTemplate($name, $resetUrl) {
        return "
        <!DOCTYPE html>
        <html lang='es'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <style>
                body { 
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
                    line-height: 1.6; 
                    color: #333; 
                    margin: 0;
                    padding: 0;
                    background-color: #f4f4f4;
                }
                .container { 
                    max-width: 600px; 
                    margin: 20px auto; 
                    background: white;
                    border-radius: 10px;
                    overflow: hidden;
                    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                }
                .header { 
                    background: linear-gradient(135deg, #CAA847 0%, #B59738 100%); 
                    color: white; 
                    padding: 40px 30px; 
                    text-align: center;
                }
                .header h1 {
                    margin: 0;
                    font-size: 28px;
                    font-weight: 600;
                }
                .content { 
                    padding: 40px 30px;
                }
                .button-container {
                    text-align: center;
                    margin: 30px 0;
                }
                .button { 
                    display: inline-block; 
                    padding: 15px 40px; 
                    background: #B5D2C0; 
                    color: white !important; 
                    text-decoration: none; 
                    border-radius: 8px; 
                    font-weight: bold;
                    font-size: 16px;
                }
                .footer { 
                    text-align: center; 
                    padding: 20px;
                    background: #f8f9fa;
                    color: #999; 
                    font-size: 12px;
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🔐 Recuperación de Contraseña</h1>
                </div>
                <div class='content'>
                    <p>Hola <strong>{$name}</strong>,</p>
                    <p>Recibimos una solicitud para restablecer tu contraseña.</p>
                    <div class='button-container'>
                        <a href='{$resetUrl}' class='button'>Restablecer Contraseña</a>
                    </div>
                    <p><strong>⏰ Este enlace expirará en 1 hora.</strong></p>
                    <p style='color: #999;'>Si no solicitaste este cambio, ignora este correo.</p>
                </div>
                <div class='footer'>
                    <p>© 2025 Skin Analyzer. Todos los derechos reservados.</p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
    
    /**
     * Template de bienvenida
     */
    private function getWelcomeTemplate($name) {
        return "
        <!DOCTYPE html>
        <html lang='es'>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #B5D2C0 0%, #40E0D0 100%); 
                         color: white; padding: 40px; text-align: center; border-radius: 10px; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🎉 ¡Tu cuenta está activa!</h1>
                </div>
                <p>Hola <strong>{$name}</strong>,</p>
                <p>Tu cuenta ha sido verificada exitosamente. Ya puedes comenzar a usar Skin Analyzer.</p>
            </div>
        </body>
        </html>
        ";
    }
}
?>