<?php
/**
 * lib/pdf_report.php
 * Builds the Blood Pressure PDF report as an FPDF object. Shared by
 * export_pdf.php (download) and email_report.php (send as attachment) so
 * both produce byte-for-byte the same report.
 */
declare(strict_types=1);
require_once __DIR__ . '/fpdf/fpdf.php';

class BPReportPDF extends FPDF
{
    public string $rangeLabel = '';

    function Header()
    {
        $this->SetFillColor(28, 61, 90); // navy
        $this->Rect(0, 0, 210, 22, 'F');
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Helvetica', 'B', 16);
        $this->SetXY(10, 6);
        $this->Cell(0, 8, 'Blood Pressure Report', 0, 1);
        $this->SetFont('Helvetica', '', 9);
        $this->SetXY(10, 14);
        $this->Cell(0, 6, $this->rangeLabel, 0, 1);
        $this->SetTextColor(0, 0, 0);
        $this->Ln(12);
    }

    function Footer()
    {
        $this->SetY(-15);
        $this->SetFont('Helvetica', 'I', 8);
        $this->SetTextColor(120, 120, 120);
        $this->Cell(0, 10, 'Generated ' . date('d M Y, H:i') . '  |  Page ' . $this->PageNo(), 0, 0, 'C');
    }
}

function bp_report_table_header(FPDF $pdf, array $colW, array $headers): void
{
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->SetFillColor(28, 61, 90);
    $pdf->SetTextColor(255, 255, 255);
    foreach ($headers as $i => $htext) {
        $pdf->Cell($colW[$i], 7, $htext, 0, 0, 'L', true);
    }
    $pdf->Ln();
    $pdf->SetTextColor(0, 0, 0);
}

/**
 * @param array $readings All readings, sorted oldest -> newest (as returned by the readings query).
 * @param string|null $chartImagePath Path to a PNG of the trend chart, or null to omit it.
 */
function build_bp_report_pdf(array $readings, ?string $chartImagePath): BPReportPDF
{
    $count = count($readings);
    $avgSys = round(array_sum(array_column($readings, 'systolic')) / $count, 1);
    $avgDia = round(array_sum(array_column($readings, 'diastolic')) / $count, 1);
    $maxSys = max(array_column($readings, 'systolic'));
    $maxDia = max(array_column($readings, 'diastolic'));
    $highCount = 0;
    foreach ($readings as $r) {
        if (is_high_systolic((int)$r['systolic']) || is_high_diastolic((int)$r['diastolic'])) $highCount++;
    }
    $firstDate = date('d M Y', strtotime($readings[0]['reading_at']));
    $lastDate = date('d M Y', strtotime($readings[$count - 1]['reading_at']));

    $pdf = new BPReportPDF('P', 'mm', 'A4');
    $pdf->rangeLabel = "Readings from {$firstDate} to {$lastDate}";
    $pdf->AliasNbPages();
    $pdf->SetAutoPageBreak(true, 20);
    $pdf->AddPage();

    // --- Summary cards ---
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->SetTextColor(28, 61, 90);
    $pdf->Cell(0, 7, 'Summary', 0, 1);
    $pdf->SetTextColor(0, 0, 0);

    $cardW = 45; $cardH = 22; $gap = 5; $startX = 10;
    $cards = [
        ['Total Readings', (string)$count, false],
        ['Avg BP', "{$avgSys} / {$avgDia}", ($avgSys > BP_HIGH_SYSTOLIC || $avgDia > BP_HIGH_DIASTOLIC)],
        ['Highest BP', "{$maxSys} / {$maxDia}", ($maxSys > BP_HIGH_SYSTOLIC || $maxDia > BP_HIGH_DIASTOLIC)],
        ['High Readings', "{$highCount} of {$count}", $highCount > 0],
    ];
    $y = $pdf->GetY();
    foreach ($cards as $i => [$label, $value, $flag]) {
        $x = $startX + $i * ($cardW + $gap);
        $pdf->SetXY($x, $y);
        $pdf->SetDrawColor(223, 228, 232);
        $pdf->SetFillColor(249, 250, 251);
        $pdf->Rect($x, $y, $cardW, $cardH, 'DF');
        $pdf->SetXY($x + 3, $y + 3);
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->SetTextColor(107, 122, 134);
        $pdf->Cell($cardW - 6, 5, $label, 0, 2);
        $pdf->SetX($x + 3);
        $pdf->SetFont('Helvetica', 'B', 14);
        if ($flag) { $pdf->SetTextColor(209, 56, 47); } else { $pdf->SetTextColor(28, 61, 90); }
        $pdf->Cell($cardW - 6, 8, $value, 0, 2);
    }
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetY($y + $cardH + 8);

    // --- Chart image ---
    if ($chartImagePath) {
        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->SetTextColor(28, 61, 90);
        $pdf->Cell(0, 7, 'Trend', 0, 1);
        $pdf->SetTextColor(0, 0, 0);
        [$imgW, $imgH] = getimagesize($chartImagePath);
        $renderW = 190;
        $renderH = $renderW * ($imgH / $imgW);
        $maxH = 90;
        if ($renderH > $maxH) { $renderH = $maxH; $renderW = $renderH * ($imgW / $imgH); }
        $pdf->Image($chartImagePath, 10, $pdf->GetY(), $renderW, $renderH, 'PNG');
        $pdf->SetY($pdf->GetY() + $renderH + 8);
    }

    // --- Legend ---
    $pdf->SetFont('Helvetica', 'I', 8);
    $pdf->SetTextColor(107, 122, 134);
    $pdf->Cell(0, 5, 'Values shown in red exceed 140 mmHg (systolic) or 90 mmHg (diastolic).', 0, 1);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->Ln(3);

    // --- Table ---
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->SetTextColor(28, 61, 90);
    $pdf->Cell(0, 7, 'Reading Log', 0, 1);
    $pdf->SetTextColor(0, 0, 0);

    $colW = [25, 18, 22, 22, 16, 32, 55]; // Date, Time, Sys, Dia, Pulse, Category, Notes
    $tableHeaders = ['Date', 'Time', 'Sys', 'Dia', 'Pulse', 'Category', 'Notes'];

    bp_report_table_header($pdf, $colW, $tableHeaders);
    $pdf->SetFont('Helvetica', '', 9);
    $rowNum = 0;
    foreach (array_reverse($readings) as $r) {
        if ($pdf->GetY() > 265) {
            $pdf->AddPage();
            bp_report_table_header($pdf, $colW, $tableHeaders);
            $pdf->SetFont('Helvetica', '', 9);
        }
        $rowNum++;
        $fill = $rowNum % 2 === 0;
        $pdf->SetFillColor(247, 249, 250);

        [$dt, $tm] = explode(' ', $r['reading_at']) + [1 => ''];
        $sys = (int)$r['systolic'];
        $dia = (int)$r['diastolic'];
        $sysHigh = is_high_systolic($sys);
        $diaHigh = is_high_diastolic($dia);
        [$catLabel, $catColorHex] = bp_category($sys, $dia);
        [$cr, $cg, $cb] = sscanf($catColorHex, '#%02x%02x%02x');

        $pdf->Cell($colW[0], 6.5, $dt, 0, 0, 'L', $fill);
        $pdf->Cell($colW[1], 6.5, substr($tm, 0, 5), 0, 0, 'L', $fill);

        if ($sysHigh) { $pdf->SetTextColor(209, 56, 47); $pdf->SetFont('Helvetica', 'B', 9); }
        $pdf->Cell($colW[2], 6.5, (string)$sys, 0, 0, 'L', $fill);
        if ($sysHigh) { $pdf->SetTextColor(0, 0, 0); $pdf->SetFont('Helvetica', '', 9); }

        if ($diaHigh) { $pdf->SetTextColor(209, 56, 47); $pdf->SetFont('Helvetica', 'B', 9); }
        $pdf->Cell($colW[3], 6.5, (string)$dia, 0, 0, 'L', $fill);
        if ($diaHigh) { $pdf->SetTextColor(0, 0, 0); $pdf->SetFont('Helvetica', '', 9); }

        $pdf->Cell($colW[4], 6.5, $r['pulse'] ? (string)(int)$r['pulse'] : '-', 0, 0, 'L', $fill);

        $pdf->SetTextColor($cr, $cg, $cb);
        $pdf->Cell($colW[5], 6.5, $catLabel, 0, 0, 'L', $fill);
        $pdf->SetTextColor(0, 0, 0);

        $notes = (string)($r['notes'] ?? '');
        if (strlen($notes) > 32) $notes = substr($notes, 0, 29) . '...';
        $pdf->Cell($colW[6], 6.5, $notes, 0, 0, 'L', $fill);
        $pdf->Ln();
    }

    return $pdf;
}

/** Saves the client-captured chart PNG (data URL) to a temp file. Returns the path or null. */
function save_chart_image_from_post(?string $dataUrl): ?string
{
    if (!$dataUrl || !str_starts_with($dataUrl, 'data:image/png;base64,')) {
        return null;
    }
    $binary = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')));
    if ($binary === false) {
        return null;
    }
    $path = sys_get_temp_dir() . '/bp_chart_' . uniqid() . '.png';
    file_put_contents($path, $binary);
    return $path;
}
