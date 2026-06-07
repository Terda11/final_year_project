<?php

// Include PHPMailer files
require 'phpmailer/PHPMailer.php';
require 'phpmailer/SMTP.php';
require 'phpmailer/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$mail = new PHPMailer(true);

try {
    // Server settings
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'systemlive100@gmail.com';
    $mail->Password   = 'bswcdfbbfvzcukbh'; // 🔴 put your app password here (no spaces)
    $mail->SMTPSecure = 'tls';
    $mail->Port       = 587;

    // Sender
    $mail->setFrom('systemlive100@gmail.com', 'Smart Agri System');

    // Receiver (change this to your real email for testing)
    $mail->addAddress('remyrukundo664@gmail.com');

    // Email content
    $mail->isHTML(true);
    $mail->Subject = 'Smart Agri Test Email';
    $mail->Body    = 'Hello 👋<br><br>Your Smart Agri email system is working successfully!';

    $mail->send();
    echo "✅ Email sent successfully!";

} catch (Exception $e) {
    echo "❌ Email could not be sent.<br>";
    echo "Error: " . $mail->ErrorInfo;
}