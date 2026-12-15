<?php
declare(strict_types=1);

namespace Panasalud;

use PHPMailer\PHPMailer\PHPMailer;

final class Mailer
{
    public static function sendCode(string $recipient, string $displayName, string $code, string $purpose, ?string $username = null): void
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Timeout = 10;
        $mail->Timelimit = 15;
        $mail->Host = \app_env('MAIL_HOST', '127.0.0.1');
        $mail->Port = (int) \app_env('MAIL_PORT', '1025');
        $mail->SMTPAuth = \app_env('MAIL_USERNAME', '') !== '';
        $mail->Username = \app_env('MAIL_USERNAME', '');
        $mail->Password = \app_env('MAIL_PASSWORD', '');
        $encryption = strtolower(\app_env('MAIL_ENCRYPTION', '') ?? '');
        if ($encryption === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        }

        $mail->CharSet = 'UTF-8';
        $mail->setFrom(\app_env('MAIL_FROM_ADDRESS', 'no-reply@panasalud.local'), \app_env('MAIL_FROM_NAME', 'Panasalud'));
        $mail->addAddress($recipient, $displayName);
        $mail->isHTML(false);
        $purposeLabel = match ($purpose) {
            'STAFF_LOGIN'=>'Ingreso del personal', 'PATIENT_LOGIN'=>'Ingreso de pacientes',
            'EMAIL_VERIFY'=>'Verificación de correo', 'PASSWORD_RESET'=>'Recuperación de contraseña',
            default=>'Verificación de seguridad'
        };
        // El personal se identifica por su nombre de usuario; los pacientes, por su correo.
        // El usuario interno de un paciente (PAT-…) nunca debe aparecer en el mensaje.
        $account = $purpose === 'STAFF_LOGIN' ? $username : $recipient;
        $accountLabel = $account !== null ? preg_replace('/[\r\n]+/', '', $account) : null;
        $mail->Subject = $purposeLabel . ($accountLabel !== null ? ' · ' . $accountLabel : '') . ' | PanaSalud';
        $mail->Body = "Hola {$displayName},\n\nTu código de seguridad es: {$code}\n\nVence en 10 minutos. Si no solicitaste este código, ignora este mensaje.\n\nPanasalud";
        $mail->Body = "Trámite: {$purposeLabel}\n" . ($accountLabel !== null ? ($purpose === 'STAFF_LOGIN' ? 'Usuario' : 'Correo') . ": {$accountLabel}\n" : '') . "\n" . $mail->Body;
        $mail->send();
    }
}