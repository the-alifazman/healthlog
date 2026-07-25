<?php
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/lib/chart_image.php';
require __DIR__ . '/lib/pdf_report.php';

$pdo = get_db();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    $_SESSION['flash_error'] = 'Your session expired, please try again.';
    header('Location: index.php');
    exit;
}

$recipient = trim($_POST['recipient_email'] ?? '');
$remember = isset($_POST['remember_email']);

if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['flash_error'] = 'Please enter a valid email address.';
    header('Location: index.php');
    exit;
}

$readings = $pdo->query('SELECT * FROM readings ORDER BY reading_at ASC')->fetchAll(PDO::FETCH_ASSOC);
if (!$readings) {
    $_SESSION['flash_error'] = 'No readings to email yet.';
    header('Location: index.php');
    exit;
}

$chartImagePath = save_chart_image_from_post($_POST['chart_image'] ?? null);
$pdf = build_bp_report_pdf($readings, $chartImagePath);
$pdfContent = $pdf->Output('S'); // return the PDF as a string instead of sending it to the browser

if ($chartImagePath && file_exists($chartImagePath)) {
    unlink($chartImagePath);
}

$filename = 'BP_Report_' . date('Ymd_His') . '.pdf';
$boundary = md5(uniqid((string)mt_rand(), true));

$subject = 'Your Blood Pressure Report';
$bodyText = "Hi,\r\n\r\nAttached is your blood pressure report, generated on "
    . date('d M Y, H:i') . ".\r\n\r\n"
    . "Total readings: " . count($readings) . "\r\n\r\n"
    . "-- Blood Pressure Tracker";

$headers  = 'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM_ADDRESS . ">\r\n";
$headers .= "MIME-Version: 1.0\r\n";
$headers .= 'Content-Type: multipart/mixed; boundary="' . $boundary . "\"\r\n";

$body  = "--{$boundary}\r\n";
$body .= "Content-Type: text/plain; charset=UTF-8\r\n";
$body .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
$body .= $bodyText . "\r\n\r\n";

$body .= "--{$boundary}\r\n";
$body .= 'Content-Type: application/pdf; name="' . $filename . "\"\r\n";
$body .= "Content-Transfer-Encoding: base64\r\n";
$body .= 'Content-Disposition: attachment; filename="' . $filename . "\"\r\n\r\n";
$body .= chunk_split(base64_encode($pdfContent)) . "\r\n";
$body .= "--{$boundary}--";

$sent = @mail($recipient, $subject, $body, $headers);

if ($sent) {
    if ($remember) {
        $stmt = $pdo->prepare('UPDATE users SET notify_email = ? WHERE id = ?');
        $stmt->execute([$recipient, $user['id']]);
    }
    $_SESSION['flash_success'] = 'Report emailed to ' . $recipient . '.';
} else {
    $_SESSION['flash_error'] = "Could not send the email. Your host's mail() function may not be configured — check with your hosting provider, or see the README.";
}

header('Location: index.php');
exit;
