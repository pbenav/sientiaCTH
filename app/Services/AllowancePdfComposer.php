<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Compone un único documento PDF a partir de un PDF base (Justificación de Dieta o Dossier)
 * añadiendo opcionalmente anexos ordenados de:
 *  - Tickets y justificantes de gasto (imágenes optimizadas y archivos PDF completos)
 *  - Documentos acreditativos: actas, certificados, títulos/diplomas (imágenes y archivos PDF completos)
 */
class AllowancePdfComposer
{
    public function appendAttachments(string $basePdfBytes, array $items): string
    {
        if (empty($items)) {
            return $basePdfBytes;
        }

        $tmpDir = sys_get_temp_dir() . '/sientia_cth_allowance_pdf_' . Str::uuid()->toString();
        @mkdir($tmpDir, 0750, true);

        try {
            $parts = [];
            $basePath = $tmpDir . '/000_base.pdf';
            file_put_contents($basePath, $basePdfBytes);
            $parts[] = $basePath;

            $seq = 1;
            $grouped = [
                'receipt'       => array_values(array_filter($items, fn($i) => ($i['section'] ?? '') === 'receipt')),
                'accreditation' => array_values(array_filter($items, fn($i) => ($i['section'] ?? '') === 'accreditation')),
            ];

            $sectionMeta = [
                'receipt' => [
                    'badge'  => 'ANEXO DE JUSTIFICANTES DE GASTO',
                    'title'  => 'Tickets, Facturas y Justificantes de Gasto',
                    'accent' => '#b45309',
                    'bg'     => '#fffbeb',
                ],
                'accreditation' => [
                    'badge'  => 'ANEXO DE DOCUMENTOS ACREDITATIVOS',
                    'title'  => 'Actas, Certificados y Títulos Acreditativos',
                    'accent' => '#0369a1',
                    'bg'     => '#f0f9ff',
                ],
            ];

            foreach (['receipt', 'accreditation'] as $sectionKey) {
                $sectionItems = $grouped[$sectionKey];
                if (empty($sectionItems)) {
                    continue;
                }

                $imageItems = [];
                $pdfItems = [];

                foreach ($sectionItems as $item) {
                    $disk = $item['disk'] ?? 'local';
                    $path = $item['file_path'] ?? '';
                    if ($path === '' || !Storage::disk($disk)->exists($path)) {
                        continue;
                    }

                    if (!empty($item['is_image'])) {
                        $absPath = Storage::disk($disk)->path($path);
                        $raw = Storage::disk($disk)->get($path);
                        $mime = $item['mime_type'] ?: 'image/jpeg';
                        [$optBytes, $optMime] = $this->optimizeImageForPdf($raw, $mime, $absPath);
                        $imageItems[] = [
                            'allowance_title' => $item['allowance_title'] ?? '',
                            'label'           => $item['label'] ?? 'Adjunto',
                            'type_label'      => $item['type_label'] ?? null,
                            'amount'          => $item['amount'] ?? null,
                            'data_uri'        => 'data:' . $optMime . ';base64,' . base64_encode($optBytes),
                        ];
                    } elseif (!empty($item['is_pdf'])) {
                        $pdfItems[] = [
                            'allowance_title' => $item['allowance_title'] ?? '',
                            'label'           => $item['label'] ?? 'Documento PDF',
                            'type_label'      => $item['type_label'] ?? null,
                            'amount'          => $item['amount'] ?? null,
                            'abs_path'        => Storage::disk($disk)->path($path),
                        ];
                    }
                }

                if (!empty($imageItems)) {
                    $annexPdf = Pdf::loadView('pdf.allowance-annex-images', [
                        'section' => $sectionMeta[$sectionKey],
                        'images'  => $imageItems,
                        'pdfList' => [],
                    ])->setPaper('a4', 'portrait')->output();

                    $imgPdfPath = sprintf('%s/%03d_%s_images.pdf', $tmpDir, $seq++, $sectionKey);
                    file_put_contents($imgPdfPath, $annexPdf);
                    $parts[] = $imgPdfPath;
                }

                if (!empty($pdfItems)) {
                    if (empty($imageItems)) {
                        $coverPdf = Pdf::loadView('pdf.allowance-annex-images', [
                            'section' => $sectionMeta[$sectionKey],
                            'images'  => [],
                            'pdfList' => $pdfItems,
                        ])->setPaper('a4', 'portrait')->output();

                        $coverPath = sprintf('%s/%03d_%s_cover.pdf', $tmpDir, $seq++, $sectionKey);
                        file_put_contents($coverPath, $coverPdf);
                        $parts[] = $coverPath;
                    }

                    foreach ($pdfItems as $pdfItem) {
                        if (!is_readable($pdfItem['abs_path'])) {
                            continue;
                        }
                        $copyPath = sprintf('%s/%03d_%s_doc.pdf', $tmpDir, $seq++, $sectionKey);
                        copy($pdfItem['abs_path'], $copyPath);
                        if ($this->isMergeablePdf($copyPath)) {
                            $parts[] = $copyPath;
                        } else {
                            Log::warning('AllowancePdfComposer (CTH): PDF omitido por estar protegido o dañado', [
                                'label' => $pdfItem['label'],
                            ]);
                        }
                    }
                }
            }

            if (count($parts) === 1) {
                return $basePdfBytes;
            }

            $mergedPath = $tmpDir . '/merged_final.pdf';
            if ($this->mergePdfFiles($parts, $mergedPath) && is_file($mergedPath) && filesize($mergedPath) > 0) {
                return (string) file_get_contents($mergedPath);
            }

            Log::error('AllowancePdfComposer (CTH): no se pudieron fusionar los PDFs con ningún motor disponible.');
            return $basePdfBytes;
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    protected function optimizeImageForPdf(string $rawBytes, string $mime, ?string $absPath = null): array
    {
        if (!function_exists('imagecreatefromstring')) {
            return [$rawBytes, $mime];
        }

        if (strlen($rawBytes) < 250000 && !str_contains(strtolower($mime), 'jpeg') && !str_contains(strtolower($mime), 'jpg')) {
            return [$rawBytes, $mime];
        }

        try {
            $img = @imagecreatefromstring($rawBytes);
            if (!$img) {
                return [$rawBytes, $mime];
            }

            if ($absPath && is_readable($absPath) && function_exists('exif_read_data') && str_contains(strtolower($mime), 'jp')) {
                $exif = @exif_read_data($absPath);
                $orientation = (int) ($exif['Orientation'] ?? 1);
                if ($orientation === 3) {
                    $img = imagerotate($img, 180, 0);
                } elseif ($orientation === 6) {
                    $img = imagerotate($img, -90, 0);
                } elseif ($orientation === 8) {
                    $img = imagerotate($img, 90, 0);
                }
            }

            $w = imagesx($img);
            $h = imagesy($img);
            $maxDim = 1500;

            if ($w > $maxDim || $h > $maxDim) {
                $ratio = min($maxDim / max(1, $w), $maxDim / max(1, $h));
                $newW = max(1, (int) round($w * $ratio));
                $newH = max(1, (int) round($h * $ratio));
                $resized = imagecreatetruecolor($newW, $newH);
                $white = imagecolorallocate($resized, 255, 255, 255);
                imagefilledrectangle($resized, 0, 0, $newW, $newH, $white);
                imagecopyresampled($resized, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);
                imagedestroy($img);
                $img = $resized;
            }

            ob_start();
            imagejpeg($img, null, 80);
            $jpegBytes = ob_get_clean();
            imagedestroy($img);

            if (is_string($jpegBytes) && strlen($jpegBytes) > 0) {
                return [$jpegBytes, 'image/jpeg'];
            }
        } catch (\Throwable $e) {
            Log::debug('AllowancePdfComposer (CTH): optimizeImageForPdf fallback: ' . $e->getMessage());
        }

        return [$rawBytes, $mime];
    }

    protected function isMergeablePdf(string $filePath): bool
    {
        $header = @file_get_contents($filePath, false, null, 0, 8);
        if (!is_string($header) || !str_starts_with($header, '%PDF-')) {
            return false;
        }

        $qpdf = $this->findBinary('qpdf');
        if ($qpdf && $this->canRunProcess()) {
            try {
                $check = new Process([$qpdf, '--check', $filePath]);
                $check->setTimeout(10);
                $check->run();
                return in_array($check->getExitCode(), [0, 3], true);
            } catch (\Throwable) {
                return true;
            }
        }

        return true;
    }

    protected function mergePdfFiles(array $inputFiles, string $outputFile): bool
    {
        if ($this->canRunProcess()) {
            if ($bin = $this->findBinary('qpdf')) {
                try {
                    $cmd = array_merge([$bin, '--empty', '--pages'], $inputFiles, ['--', $outputFile]);
                    $proc = new Process($cmd);
                    $proc->setTimeout(30);
                    $proc->run();
                    if (in_array($proc->getExitCode(), [0, 3], true) && is_file($outputFile) && filesize($outputFile) > 0) {
                        return true;
                    }
                } catch (\Throwable $e) {
                    Log::warning('AllowancePdfComposer (CTH) qpdf failed: ' . $e->getMessage());
                }
            }

            if ($bin = $this->findBinary('pdfunite')) {
                try {
                    $cmd = array_merge([$bin], $inputFiles, [$outputFile]);
                    $proc = new Process($cmd);
                    $proc->setTimeout(30);
                    $proc->run();
                    if ($proc->isSuccessful() && is_file($outputFile) && filesize($outputFile) > 0) {
                        return true;
                    }
                } catch (\Throwable $e) {
                    Log::warning('AllowancePdfComposer (CTH) pdfunite failed: ' . $e->getMessage());
                }
            }

            if ($bin = $this->findBinary('gs')) {
                try {
                    $cmd = array_merge(
                        [$bin, '-dBATCH', '-dNOPAUSE', '-q', '-sDEVICE=pdfwrite', '-sOutputFile=' . $outputFile],
                        $inputFiles
                    );
                    $proc = new Process($cmd);
                    $proc->setTimeout(45);
                    $proc->run();
                    if ($proc->isSuccessful() && is_file($outputFile) && filesize($outputFile) > 0) {
                        return true;
                    }
                } catch (\Throwable $e) {
                    Log::warning('AllowancePdfComposer (CTH) gs failed: ' . $e->getMessage());
                }
            }
        }

        if (class_exists(\setasign\Fpdi\Fpdi::class)) {
            try {
                $fpdi = new \setasign\Fpdi\Fpdi();
                $importedAny = false;
                foreach ($inputFiles as $file) {
                    try {
                        $pageCount = $fpdi->setSourceFile($file);
                        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                            $tplId = $fpdi->importPage($pageNo);
                            $size = $fpdi->getTemplateSize($tplId);
                            $orientation = ($size['width'] > $size['height']) ? 'L' : 'P';
                            $fpdi->AddPage($orientation, [$size['width'], $size['height']]);
                            $fpdi->useTemplate($tplId);
                            $importedAny = true;
                        }
                    } catch (\Throwable $inner) {
                        Log::warning('AllowancePdfComposer (CTH) FPDI omitió un archivo: ' . $inner->getMessage());
                    }
                }
                if ($importedAny) {
                    $fpdi->Output('F', $outputFile);
                    if (is_file($outputFile) && filesize($outputFile) > 0) {
                        return true;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('AllowancePdfComposer (CTH) FPDI fallback failed: ' . $e->getMessage());
            }
        }

        return false;
    }

    protected function canRunProcess(): bool
    {
        return function_exists('proc_open');
    }

    protected function findBinary(string $binary): ?string
    {
        foreach (["/usr/bin/{$binary}", "/usr/local/bin/{$binary}", "/bin/{$binary}"] as $candidate) {
            if (@is_executable($candidate)) {
                return $candidate;
            }
        }

        if ($this->canRunProcess()) {
            try {
                $proc = new Process(['which', $binary]);
                $proc->run();
                $found = trim($proc->getOutput());
                if ($proc->isSuccessful() && $found !== '') {
                    return $found;
                }
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    protected function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            @unlink($dir . '/' . $entry);
        }
        @rmdir($dir);
    }
}
