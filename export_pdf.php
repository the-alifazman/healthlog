<?php
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/lib/chart_image.php';
require __DIR__ . '/lib/pdf_report.php';

if (!csrf_verify()) {
    die('Your session expired. Please go back and try exporting again.');
}

$pdo = get_db();
$readings = $pdo->query('SELECT * FROM readings ORDER BY reading_at ASC')->fetchAll(PDO::FETCH_ASSOC);

if (!$readings) {
    die('No readings to export yet.');
}

$chartImagePath = save_chart_image_from_post($_POST['chart_image'] ?? null);

$pdf = build_bp_report_pdf($readings, $chartImagePath);
$pdf->Output('D', 'BP_Report_' . date('Ymd_His') . '.pdf');

if ($chartImagePath && file_exists($chartImagePath)) {
    unlink($chartImagePath);
}
