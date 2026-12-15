<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require dirname(__DIR__).'/src/bootstrap.php';
$mail=new \PHPMailer\PHPMailer\PHPMailer(true);
try {
    if (app_env('MAIL_HOST')!=='smtp.gmail.com' || app_env('MAIL_PORT')!=='587' || strtolower(app_env('MAIL_ENCRYPTION',''))!=='tls' || !app_env('MAIL_USERNAME') || !app_env('MAIL_PASSWORD')) {
        echo "SMTP_CONFIG=INCOMPLETA_PARA_GMAIL\n";exit(1);
    }
    $mail->isSMTP();$mail->Host=app_env('MAIL_HOST');$mail->Port=587;
    $mail->SMTPAuth=true;$mail->Username=app_env('MAIL_USERNAME');$mail->Password=app_env('MAIL_PASSWORD');
    $mail->SMTPSecure=\PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->SMTPDebug=0;$mail->Timeout=10;$mail->Timelimit=15;
    $mail->setFrom(app_env('MAIL_FROM_ADDRESS',''),app_env('MAIL_FROM_NAME','PanaSalud'));
    if (strcasecmp(app_env('MAIL_FROM_ADDRESS',''),app_env('MAIL_USERNAME',''))!==0) throw new RuntimeException();
    if (!$mail->smtpConnect()) throw new RuntimeException();
    $mail->smtpClose();echo "SMTP_TLS_AUTH=PASS\nMENSAJE_ENVIADO=NO\nENTREGA_PIN=PENDIENTE_DE_PRUEBA_WEB\n";
} catch (Throwable $e) {
    $reply=$mail->getSMTPInstance()->getLastReply();
    $status=preg_match('/^([0-9]{3})/',$reply,$m)?$m[1]:'NO_DISPONIBLE';
    echo "SMTP_TLS_AUTH=FAIL\nSMTP_REPLY_CODE=",$status,"\n";
    exit(1);
}
