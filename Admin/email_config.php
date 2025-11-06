<?php
// Email Configuration
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'johnmarcopuri82@gmail.com');
define('SMTP_PASSWORD', 'gsfnhuesxoglxyvm'); // ⚠️ Make sure this is an App Password, not your regular Gmail password
define('SMTP_FROM_EMAIL', 'johnmarcopuri82@gmail.com');
define('SMTP_FROM_NAME', 'BATAS Financial Assistance');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// Find and load PHPMailer
$autoloadPaths = [
    __DIR__ . '/../vendor/autoload.php',           // Parent folder
    __DIR__ . '/vendor/autoload.php',              // Same folder
    __DIR__ . '/../../vendor/autoload.php',        // Two levels up
    $_SERVER['DOCUMENT_ROOT'] . '/Capstone/vendor/autoload.php',  // Root
    'C:/xampp/htdocs/Capstone/vendor/autoload.php' // Absolute path (Windows)
];

$autoloadFound = false;
foreach ($autoloadPaths as $path) {
    if (file_exists($path)) {
        require_once $path;
        $autoloadFound = true;
        error_log("✅ PHPMailer loaded from: {$path}");
        break;
    }
}

if (!$autoloadFound) {
    $errorMsg = "❌ PHPMailer not found! Install it with: composer require phpmailer/phpmailer\n";
    $errorMsg .= "Searched in: " . implode(', ', $autoloadPaths);
    error_log($errorMsg);
    
    // Return error function instead of dying
    function sendEmail($toEmail, $toName, $subject, $htmlBody) {
        error_log("❌ Cannot send email - PHPMailer not installed");
        return ['success' => false, 'message' => 'PHPMailer not installed'];
    }
    return;
}

function sendEmail($toEmail, $toName, $subject, $htmlBody) {
    // Validate email
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        error_log("❌ Invalid email address: {$toEmail}");
        return ['success' => false, 'message' => 'Invalid email address'];
    }
    
    $mail = new PHPMailer(true);
    
    try {
        // Uncomment for debugging
        // $mail->SMTPDebug = SMTP::DEBUG_SERVER;
        // $mail->Debugoutput = function($str, $level) {
        //     error_log("PHPMailer: $str");
        // };
        
        // Server settings
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;
        $mail->Timeout    = 30;
        
        // Recipients
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addAddress($toEmail, $toName);
        $mail->addReplyTo(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        
        // Content
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags($htmlBody);
        
        $mail->send();
        error_log("✅ Email sent successfully to: {$toEmail} | Subject: {$subject}");
        return ['success' => true, 'message' => 'Email sent successfully'];
        
    } catch (Exception $e) {
        error_log("❌ Email Error to {$toEmail}: {$mail->ErrorInfo}");
        return ['success' => false, 'message' => "Email error: {$mail->ErrorInfo}"];
    }
}

function getEmailTemplate($title, $content, $actionUrl = '', $actionText = '') {
    $actionButton = '';
    if ($actionUrl && $actionText) {
        $actionButton = "
            <tr>
                <td style='padding: 30px 0; text-align: center;'>
                    <a href='{$actionUrl}' style='background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%); color: white; padding: 14px 32px; text-decoration: none; border-radius: 12px; font-weight: 600; display: inline-block;'>{$actionText}</a>
                </td>
            </tr>
        ";
    }
    
    return "
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    </head>
    <body style='margin: 0; padding: 0; font-family: Arial, sans-serif; background-color: #f4f4f4;'>
        <table role='presentation' style='width: 100%; border-collapse: collapse;'>
            <tr>
                <td style='padding: 40px 0;'>
                    <table role='presentation' style='max-width: 600px; margin: 0 auto; background-color: white; border-radius: 16px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.1);'>
                        <tr>
                            <td style='background: linear-gradient(135deg, #C41E3A 0%, #E84855 100%); padding: 30px; text-align: center;'>
                                <h1 style='margin: 0; color: white; font-size: 28px; font-weight: 900;'>🌶️ BATAS</h1>
                                <p style='margin: 5px 0 0 0; color: rgba(255,255,255,0.9); font-size: 14px;'>Financial Assistance Portal</p>
                            </td>
                        </tr>
                        <tr>
                            <td style='padding: 30px 40px 20px 40px;'>
                                <h2 style='margin: 0; color: #1A1A1A; font-size: 24px; font-weight: 700;'>{$title}</h2>
                            </td>
                        </tr>
                        <tr>
                            <td style='padding: 0 40px 30px 40px; color: #555555; font-size: 16px; line-height: 1.6;'>
                                {$content}
                            </td>
                        </tr>
                        {$actionButton}
                        <tr>
                            <td style='background-color: #f8f9fa; padding: 30px 40px; text-align: center; border-top: 2px solid #e9ecef;'>
                                <p style='margin: 0 0 10px 0; color: #888888; font-size: 14px;'>
                                    This is an automated message from BATAS Financial Assistance Portal.
                                </p>
                                <p style='margin: 0; color: #888888; font-size: 12px;'>
                                    If you have any questions, please contact our office.
                                </p>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </body>
    </html>
    ";
}
?>