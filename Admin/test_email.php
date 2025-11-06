<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>Email Test</h1>";

// Check if PHPMailer exists
echo "<h3>Checking PHPMailer installation...</h3>";
$vendorPaths = [
    __DIR__ . '/../vendor/autoload.php',
    __DIR__ . '/vendor/autoload.php',
    'C:/xampp/htdocs/Capstone/vendor/autoload.php'
];

$found = false;
foreach ($vendorPaths as $path) {
    if (file_exists($path)) {
        echo "✅ Found: {$path}<br>";
        $found = true;
    } else {
        echo "❌ Not found: {$path}<br>";
    }
}

if (!$found) {
    echo "<h2 style='color: red;'>❌ PHPMailer is NOT installed!</h2>";
    echo "<p>Run this command in terminal:</p>";
    echo "<pre>cd C:\\xampp\\htdocs\\Capstone\\Admin\ncomposer require phpmailer/phpmailer</pre>";
    exit;
}

echo "<hr>";
echo "<h3>Testing email send...</h3>";

require_once 'email_config.php';

$testEmail = 'johnmarcopuri82@gmail.com'; // Your email
$result = sendEmail(
    $testEmail,
    'Test User',
    'Test Email from BATAS - ' . date('Y-m-d H:i:s'),
    getEmailTemplate(
        'Test Email',
        '<p>This is a test email sent at <strong>' . date('Y-m-d H:i:s') . '</strong></p><p>If you receive this, email configuration is working correctly!</p>',
        'http://localhost/Capstone/Admin/index.php',
        'Visit Portal'
    )
);

echo '<pre>';
print_r($result);
echo '</pre>';

if ($result['success']) {
    echo '<h2 style="color: green;">✅ Email sent successfully!</h2>';
    echo '<p>Check your inbox at: ' . $testEmail . '</p>';
} else {
    echo '<h2 style="color: red;">❌ Email failed!</h2>';
    echo '<p>Error: ' . $result['message'] . '</p>';
}

echo "<hr>";
echo "<h3>Check PHP Error Log for details:</h3>";
echo "<p>Location: " . ini_get('error_log') . "</p>";
?>