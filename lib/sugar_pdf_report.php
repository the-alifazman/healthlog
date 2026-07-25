<?php
/**
 * lib/sugar_pdf_report.php
 * Builds the Blood Sugar PDF report as an FPDF object. Shared by
 * export_sugar_pdf.php (download) and email_sugar_report.php (send).
 */
declare(strict_types=1);
require_once __DIR__ . '/fpdf/fpdf.php';

class SugarReportPDF extends FPDF
{
    public string $rangeLabel = '';

    function Header()
    {
        $this->SetFillColor(28, 61, 90); // navy
        $this->Rect(0, 0, 210, 22, 'F');
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Helvetica', 'B', 16);
        $this->SetXY(10, 6);
        $this->Cell(0, 8, 'Blood Sugar Report', 0, 1);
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

function sugar_report_table_header(FPDF $pdf, array $colW, array $headers): void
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

/** Format a glucose value without trailing zeros (5.0 -> "5", 5.4 -> "5.4"). */
function fmt_glucose(float $v): string
{
    return rtrim(rtrim(number_format($v, 1), '0'), '.');
}

/**
 * @param array $readings All readings, sorted oldest -> newest.
 * @param string|null $chartImagePath Path to a PNG of the trend chart, or null to omit it.
 */
function build_sugar_report_pdf(array $readings, ?string $chartImagePath): SugarReportPDF
{
    $count = count($readings);
    $highCount = 0;
    $highest = null;
    foreach ($readings as $r) {
        $v = (float)$r['glucose_value'];
        if (is_high_sugar($r['scenario'], $v)) $highCount++;
        if ($highest === null || $v > $highest) $highest = $v;
    }
    $fasting = array_values(array_filter($readings, fn($r) => $r['scenario'] === 'fasting'));
    $avgFasting = $fasting ? round(array_sum(array_column($fasting, 'glucose_value')) / count($fasting), 1) : null;

    $firstDate = date('d M Y', strtotime($readings[0]['reading_at']));
    $lastDate = date('d M Y', strtotime($readings[$count - 1]['reading_at']));

    $pdf = new SugarReportPDF('P', 'mm', 'A4');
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
        ['Avg Fasting', $avgFasting !== null ? fmt_glucose($avgFasting) . ' ' . SUGAR_UNIT : '-', $avgFasting !== null && $avgFasting > SUGAR_HIGH_FASTING],
        ['Highest Reading', $highest !== null ? fmt_glucose($highest) . ' ' . SUGAR_UNIT : '-', false],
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
        $pdf->SetFont('Helvetica', 'B', 13);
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
    $pdf->Cell(
        0, 5,
        'Values shown in red exceed ' . fmt_glucose(SUGAR_HIGH_FASTING) . ' ' . SUGAR_UNIT . ' (fasting) or '
            . fmt_glucose(SUGAR_HIGH_POST_MEAL) . ' ' . SUGAR_UNIT . ' (non-fasting / post-meal).',
        0, 1
    );
    $pdf->SetTextColor(0, 0, 0);
    $pdf->Ln(3);

    // --- Table ---
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->SetTextColor(28, 61, 90);
    $pdf->Cell(0, 7, 'Reading Log', 0, 1);
    $pdf->SetTextColor(0, 0, 0);

    $colW = [25, 18, 32, 28, 32, 55]; // Date, Time, Scenario, Value, Category, Notes
    $tableHeaders = ['Date', 'Time', 'Scenario', 'Value', 'Category', 'Notes'];

    sugar_report_table_header($pdf, $colW, $tableHeaders);
    $pdf->SetFont('Helvetica', '', 9);
    $rowNum = 0;
    foreach (array_reverse($readings) as $r) {
        if ($pdf->GetY() > 265) {
            $pdf->AddPage();
            sugar_report_table_header($pdf, $colW, $tableHeaders);
            $pdf->SetFont('Helvetica', '', 9);
        }
        $rowNum++;
        $fill = $rowNum % 2 === 0;
        $pdf->SetFillColor(247, 249, 250);

        [$dt, $tm] = explode(' ', $r['reading_at']) + [1 => ''];
        $value = (float)$r['glucose_value'];
        $isHigh = is_high_sugar($r['scenario'], $value);
        [$catLabel, $catColorHex] = sugar_category($r['scenario'], $value);
        [$cr, $cg, $cb] = sscanf($catColorHex, '#%02x%02x%02x');

        $pdf->Cell($colW[0], 6.5, $dt, 0, 0, 'L', $fill);
        $pdf->Cell($colW[1], 6.5, substr($tm, 0, 5), 0, 0, 'L', $fill);
        $pdf->Cell($colW[2], 6.5, sugar_scenario_label($r['scenario']), 0, 0, 'L', $fill);

        if ($isHigh) { $pdf->SetTextColor(209, 56, 47); $pdf->SetFont('Helvetica', 'B', 9); }
        $pdf->Cell($colW[3], 6.5, fmt_glucose($value) . ' ' . SUGAR_UNIT, 0, 0, 'L', $fill);
        if ($isHigh) { $pdf->SetTextColor(0, 0, 0); $pdf->SetFont('Helvetica', '', 9); }

        $pdf->SetTextColor($cr, $cg, $cb);
        $pdf->Cell($colW[4], 6.5, $catLabel, 0, 0, 'L', $fill);
        $pdf->SetTextColor(0, 0, 0);

        $notes = (string)($r['notes'] ?? '');
        if (strlen($notes) > 32) $notes = substr($notes, 0, 29) . '...';
        $pdf->Cell($colW[5], 6.5, $notes, 0, 0, 'L', $fill);
        $pdf->Ln();
    }

    return $pdf;
}
