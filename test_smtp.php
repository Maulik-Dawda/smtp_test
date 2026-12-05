<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

require __DIR__ . '/vendor/autoload.php';
$config = require __DIR__ . '/config.php';

echo "Testing SMTP connection to " . $config['smtp_host'] . ":" . $config['smtp_port'] . "...\n";
echo "Username: " . $config['smtp_username'] . "\n";
echo "Password length: " . strlen($config['smtp_password']) . "\n";

$mail = new PHPMailer(true);

try {
    $mail->SMTPDebug = SMTP::DEBUG_SERVER; // Full verbose debug output
    $mail->isSMTP();
    $mail->Host       = $config['smtp_host'];
    $mail->SMTPAuth   = $config['smtp_auth'];
    $mail->Username   = $config['smtp_username'];
    // Strip hyphens and spaces if present to be clean
    $mail->Password   = str_replace(['-', ' '], '', $config['smtp_password']);
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = $config['smtp_port'];

    $mail->setFrom($config['from_email'], $config['from_name']);
    $mail->addAddress($config['from_email'], 'Self Test');

    $mail->isHTML(false);
    $mail->Subject = 'SMTP Self Test';
    $mail->Body    = 'This is a test message to verify Microsoft 365 SMTP connectivity.';

    echo "Attempting send...\n";
    $mail->send();
    echo "\n>>> SUCCESS: SMTP Test mail sent successfully! <<<\n";
} catch (Exception $e) {
    echo "\n>>> ERROR: Mailer Error: " . $mail->ErrorInfo . " <<<\n";
}
