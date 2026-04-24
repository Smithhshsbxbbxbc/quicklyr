<?php
$to = "quickly@gmail.com"; // ЗАМЕНИ НА СВОЮ ПОЧТУ
$subject = "Test mail from Quickly";
$message = "This is a test email. If you see this, mail works!";
$headers = "From: test@kristiman.online\r\n";

if(mail($to, $subject, $message, $headers)) {
    echo "✅ Email sent successfully to: " . $to;
} else {
    echo "❌ Email sending FAILED. Check server mail settings.";
}

// Также выведи информацию о сервере
echo "\n\nServer info:\n";
echo "SMTP: " . ini_get('SMTP') . "\n";
echo "sendmail_from: " . ini_get('sendmail_from') . "\n";
?>