<?php
declare(strict_types=1);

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
