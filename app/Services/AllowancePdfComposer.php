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
 * añadiendo ordenadamente anexos de:
 *  - Tickets y justificantes de gasto
 *  - Documentos acreditativos (actas, certificados, títulos, convocatorias)
 *  - Archivos adjuntos generales
 */
class AllowancePdfComposer
{
    protected const OFFICE_EXTENSIONS = ['doc', 'docx', 'odt', 'rtf', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp'];
    protected const IMAGE_EXTENSIONS  = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];

    /**
     * Construye de forma unificada el listado de adjuntos para TravelAllowanceController y ProcessAllowanceExportJob.
     */
    public static function collectFromAllowances(
        iterable $allowances,
        bool $includeTickets,
        bool $includeAccreditations,
        bool $includeGeneral = false
    ): array {
        $items = [];
        $receiptTypes = \App\Models\TravelAllowance::RECEIPT_TYPES;
        $accreditationTypes = \App\Models\TravelAllowance::ACCREDITATION_TYPES;

        $mapAttachment = function ($allowance, $att, string $section, ?string $typeLabel, ?float $amount): array {
            return [
                'section'         => $section,
                'allowance_title' => $allowance->title,
                'label'           => $att->label ?: $att->file_name,
                'file_name'       => $att->file_name,
                'type_label'      => $typeLabel,
                'amount'          => $amount,
                'is_image'        => $att->isImage(),
                'is_pdf'          => $att->isPdf(),
                'is_office'       => method_exists($att, 'isOfficeDocument') ? $att->isOfficeDocument() : false,
                'disk'            => $att->disk,
                'file_path'       => $att->file_path,
                'mime_type'       => $att->mime_type,
            ];
        };

        foreach ($allowances as $a) {
            $attachments = $a->attachments;
            if ($includeTickets) {
                foreach ($attachments->where('category', 'receipt') as $att) {
                    $items[] = $mapAttachment(
                        $a,
                        $att,
                        'receipt',
                        $receiptTypes[$att->receipt_type] ?? 'Ticket / Justificante',
                        $att->amount !== null ? (float) $att->amount : null
                    );
                }
            }
            if ($includeAccreditations) {
                foreach ($attachments->where('category', 'accreditation') as $att) {
                    $items[] = $mapAttachment(
                        $a,
                        $att,
                        'accreditation',
                        $accreditationTypes[$att->receipt_type] ?? 'Documento acreditativo',
                        null
                    );
                }
            }
            if ($includeGeneral) {
                $generals = $attachments->filter(fn ($att) => !in_array($att->category ?? 'attachment', ['receipt', 'accreditation'], true));
                foreach ($generals as $att) {
                    $items[] = $mapAttachment($a, $att, 'attachment', 'Archivo adjunto', null);
                }
            }
        }

        return $items;
    }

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
                'attachment' => [
                    'badge'  => 'ANEXO DE ARCHIVOS ADJUNTOS',
                    'title'  => 'Archivos Adjuntos del Expediente',
                    'accent' => '#4338ca',
                    'bg'     => '#eef2ff',
                ],
            ];

            $grouped = [
                'receipt'       => [],
                'accreditation' => [],
                'attachment'    => [],
            ];
            foreach ($items as $it) {
                $sec = $it['section'] ?? 'attachment';
                if (!isset($grouped[$sec])) {
                    $sec = 'attachment';
                }
                $grouped[$sec][] = $it;
            }

            foreach (['receipt', 'accreditation', 'attachment'] as $sectionKey) {
                $sectionItems = $grouped[$sectionKey];
                if (empty($sectionItems)) {
                    continue;
                }

                $imageItems = [];
                $pdfItems = [];
                $skippedList = [];

                foreach ($sectionItems as $item) {
                    $resolved = $this->resolveItemBytes($item);
                    if (!$resolved['ok']) {
                        $skippedList[] = [
                            'label'  => $item['label'] ?? ($item['file_name'] ?? 'Adjunto'),
                            'reason' => $resolved['reason'] ?: 'Archivo no encontrado en almacenamiento',
                        ];
                        continue;
                    }

                    $rawBytes = $resolved['bytes'];
                    $mime = strtolower((string) ($resolved['mime'] ?: ($item['mime_type'] ?? '')));
                    $ext = strtolower(pathinfo((string) ($item['file_name'] ?? ($item['file_path'] ?? '')), PATHINFO_EXTENSION));

                    if ($this->looksLikePdf($rawBytes, $mime, $ext, !empty($item['is_pdf']))) {
                        $docPath = sprintf('%s/%03d_%s_raw.pdf', $tmpDir, $seq++, $sectionKey);
                        file_put_contents($docPath, $rawBytes);

                        $readyPath = $this->prepareMergeablePdf($docPath, $tmpDir);
                        if ($readyPath !== null) {
                            $pdfItems[] = [
                                'allowance_title' => $item['allowance_title'] ?? '',
                                'label'           => $item['label'] ?? ($item['file_name'] ?? 'Documento PDF'),
                                'type_label'      => $item['type_label'] ?? null,
                                'amount'          => $item['amount'] ?? null,
                                'abs_path'        => $readyPath,
                            ];
                        } else {
                            $skippedList[] = [
                                'label'  => $item['label'] ?? ($item['file_name'] ?? 'Documento PDF'),
                                'reason' => 'PDF protegido con contraseña o estructura dañada',
                            ];
                        }
                        continue;
                    }

                    if ($this->looksLikeImage($rawBytes, $mime, $ext, !empty($item['is_image']))) {
                        [$optBytes, $optMime] = $this->optimizeImageForPdf($rawBytes, $mime ?: 'image/jpeg', $resolved['abs_path']);
                        $imageItems[] = [
                            'allowance_title' => $item['allowance_title'] ?? '',
                            'label'           => $item['label'] ?? ($item['file_name'] ?? 'Imagen'),
                            'type_label'      => $item['type_label'] ?? null,
                            'amount'          => $item['amount'] ?? null,
                            'data_uri'        => 'data:' . $optMime . ';base64,' . base64_encode($optBytes),
                        ];
                        continue;
                    }

                    if ($this->looksLikeOffice($mime, $ext, !empty($item['is_office']))) {
                        $convertedPdf = $this->convertOfficeBinaryToPdf($rawBytes, $ext ?: 'docx');
                        if ($convertedPdf !== null) {
                            $docPath = sprintf('%s/%03d_%s_office.pdf', $tmpDir, $seq++, $sectionKey);
                            file_put_contents($docPath, $convertedPdf);
                            $readyPath = $this->prepareMergeablePdf($docPath, $tmpDir);
                            if ($readyPath !== null) {
                                $pdfItems[] = [
                                    'allowance_title' => $item['allowance_title'] ?? '',
                                    'label'           => $item['label'] ?? ($item['file_name'] ?? 'Documento Office'),
                                    'type_label'      => ($item['type_label'] ?? 'Documento') . ' (convertido)',
                                    'amount'          => $item['amount'] ?? null,
                                    'abs_path'        => $readyPath,
                                ];
                                continue;
                            }
                        }
                        $skippedList[] = [
                            'label'  => $item['label'] ?? ($item['file_name'] ?? 'Documento Office'),
                            'reason' => 'No se pudo convertir el documento de oficina a PDF en el servidor',
                        ];
                        continue;
                    }

                    $skippedList[] = [
                        'label'  => $item['label'] ?? ($item['file_name'] ?? 'Adjunto'),
                        'reason' => 'Formato no incrustable en PDF (' . ($ext ?: $mime ?: 'desconocido') . ')',
                    ];
                }

                if (!empty($imageItems) || (empty($pdfItems) && !empty($skippedList))) {
                    $annexPdf = Pdf::loadView('pdf.allowance-annex-images', [
                        'section'     => $sectionMeta[$sectionKey],
                        'images'      => $imageItems,
                        'pdfList'     => [],
                        'skippedList' => empty($pdfItems) ? $skippedList : [],
                    ])->setPaper('a4', 'portrait')->output();

                    $imgPdfPath = sprintf('%s/%03d_%s_images.pdf', $tmpDir, $seq++, $sectionKey);
                    file_put_contents($imgPdfPath, $annexPdf);
                    $parts[] = $imgPdfPath;
                }

                if (!empty($pdfItems)) {
                    $coverPdf = Pdf::loadView('pdf.allowance-annex-images', [
                        'section'     => $sectionMeta[$sectionKey],
                        'images'      => [],
                        'pdfList'     => $pdfItems,
                        'skippedList' => $skippedList,
                    ])->setPaper('a4', 'portrait')->output();

                    $coverPath = sprintf('%s/%03d_%s_cover.pdf', $tmpDir, $seq++, $sectionKey);
                    file_put_contents($coverPath, $coverPdf);
                    $parts[] = $coverPath;

                    foreach ($pdfItems as $pdfItem) {
                        $parts[] = $pdfItem['abs_path'];
                    }
                }
            }

            if (count($parts) === 1) {
                return $basePdfBytes;
            }

            $mergedPath = $tmpDir . '/merged_final.pdf';
            if ($this->mergePdfFiles($parts, $mergedPath, $tmpDir) && is_file($mergedPath) && filesize($mergedPath) > 0) {
                return (string) file_get_contents($mergedPath);
            }

            Log::error('AllowancePdfComposer (CTH): no se pudieron fusionar los PDFs con ningún motor disponible.');
            return $basePdfBytes;
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    protected function resolveItemBytes(array $item): array
    {
        $disk = strtolower((string) ($item['disk'] ?? 'local'));
        $path = (string) ($item['file_path'] ?? '');

        if ($path === '') {
            return ['ok' => false, 'bytes' => '', 'mime' => '', 'abs_path' => null, 'reason' => 'Ruta vacía'];
        }

        $disksToTry = array_values(array_unique(array_filter([$disk, 'local', 'public'])));
        foreach ($disksToTry as $tryDisk) {
            if (!in_array($tryDisk, ['local', 'public'], true)) {
                continue;
            }
            try {
                if (Storage::disk($tryDisk)->exists($path)) {
                    $absPath = Storage::disk($tryDisk)->path($path);
                    $bytes = (string) Storage::disk($tryDisk)->get($path);
                    if ($bytes !== '') {
                        $mime = (string) ($item['mime_type'] ?? '');
                        if ($mime === '' && function_exists('mime_content_type') && is_file($absPath)) {
                            $mime = (string) (@mime_content_type($absPath) ?: '');
                        }
                        return ['ok' => true, 'bytes' => $bytes, 'mime' => $mime, 'abs_path' => $absPath, 'reason' => null];
                    }
                }
            } catch (\Throwable) {
            }
        }

        $privateAbs = storage_path('app/private/' . ltrim($path, '/'));
        if (is_file($privateAbs) && is_readable($privateAbs)) {
            $bytes = (string) file_get_contents($privateAbs);
            if ($bytes !== '') {
                $mime = (string) ($item['mime_type'] ?? (@mime_content_type($privateAbs) ?: ''));
                return ['ok' => true, 'bytes' => $bytes, 'mime' => $mime, 'abs_path' => $privateAbs, 'reason' => null];
            }
        }

        return ['ok' => false, 'bytes' => '', 'mime' => '', 'abs_path' => null, 'reason' => 'Archivo físico no encontrado en el disco del servidor'];
    }

    protected function looksLikePdf(string $bytes, string $mime, string $ext, bool $hint): bool
    {
        if (str_contains(substr($bytes, 0, 1024), '%PDF-')) {
            return true;
        }
        return $hint || $ext === 'pdf' || in_array($mime, ['application/pdf', 'application/x-pdf', 'application/acrobat'], true);
    }

    protected function looksLikeImage(string $bytes, string $mime, string $ext, bool $hint): bool
    {
        if ($hint || str_starts_with($mime, 'image/') || in_array($ext, self::IMAGE_EXTENSIONS, true)) {
            return true;
        }
        return function_exists('getimagesizefromstring') && @getimagesizefromstring($bytes) !== false;
    }

    protected function looksLikeOffice(string $mime, string $ext, bool $hint): bool
    {
        if ($hint || in_array($ext, self::OFFICE_EXTENSIONS, true)) {
            return true;
        }
        return str_contains($mime, 'officedocument')
            || str_contains($mime, 'opendocument')
            || str_contains($mime, 'msword')
            || str_contains($mime, 'ms-excel')
            || str_contains($mime, 'ms-powerpoint');
    }

    protected function prepareMergeablePdf(string $filePath, string $tmpDir): ?string
    {
        $head = @file_get_contents($filePath, false, null, 0, 1024);
        if (!is_string($head)) {
            return null;
        }
        $pdfPos = strpos($head, '%PDF-');
        if ($pdfPos === false) {
            return null;
        }
        if ($pdfPos > 0) {
            $all = (string) @file_get_contents($filePath);
            file_put_contents($filePath, substr($all, $pdfPos));
        }

        if (!$this->canRunCommand()) {
            return $filePath;
        }

        $qpdf = $this->findBinary('qpdf');
        if ($qpdf) {
            $res = $this->execProcess([$qpdf, '--check', $filePath], 15);
            if (in_array($res['code'], [0, 3], true)) {
                return $filePath;
            }
            $cleanPath = $tmpDir . '/clean_' . basename($filePath);
            $dec = $this->execProcess([$qpdf, '--decrypt', $filePath, $cleanPath], 20);
            if (in_array($dec['code'], [0, 3], true) && is_file($cleanPath) && filesize($cleanPath) > 0) {
                return $cleanPath;
            }
            @unlink($cleanPath);
        }

        $gs = $this->findBinary('gs');
        if ($gs) {
            $gsPath = $tmpDir . '/gs_' . basename($filePath);
            $res = $this->execProcess([$gs, '-dBATCH', '-dNOPAUSE', '-q', '-sDEVICE=pdfwrite', '-sOutputFile=' . $gsPath, $filePath], 30);
            if ($res['code'] === 0 && is_file($gsPath) && filesize($gsPath) > 0) {
                return $gsPath;
            }
            @unlink($gsPath);
        }

        $pdftk = $this->findBinary('pdftk');
        if ($pdftk) {
            $tkPath = $tmpDir . '/tk_' . basename($filePath);
            $res = $this->execProcess([$pdftk, $filePath, 'output', $tkPath], 25);
            if ($res['code'] === 0 && is_file($tkPath) && filesize($tkPath) > 0) {
                return $tkPath;
            }
            @unlink($tkPath);
        }

        return $filePath;
    }

    protected function optimizeImageForPdf(string $rawBytes, string $mime, ?string $absPath = null): array
    {
        if (!function_exists('imagecreatefromstring')) {
            return [$rawBytes, $mime];
        }

        $lowerMime = strtolower($mime);
        $isNativeSimple = in_array($lowerMime, ['image/png', 'image/gif'], true) && strlen($rawBytes) < 250000;
        if ($isNativeSimple) {
            return [$rawBytes, $mime];
        }

        try {
            $img = @imagecreatefromstring($rawBytes);
            if (!$img) {
                return [$rawBytes, $mime];
            }

            if (function_exists('exif_read_data') && (str_contains($lowerMime, 'jp') || $lowerMime === '')) {
                $exif = null;
                if ($absPath && is_readable($absPath)) {
                    $exif = @exif_read_data($absPath);
                } elseif (ini_get('allow_url_fopen')) {
                    $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($rawBytes));
                }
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

            $ratio = ($w > $maxDim || $h > $maxDim)
                ? min($maxDim / max(1, $w), $maxDim / max(1, $h))
                : 1.0;
            $newW = max(1, (int) round($w * $ratio));
            $newH = max(1, (int) round($h * $ratio));

            $canvas = imagecreatetruecolor($newW, $newH);
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $newW, $newH, $white);
            imagecopyresampled($canvas, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);
            imagedestroy($img);

            ob_start();
            imagejpeg($canvas, null, 82);
            $jpegBytes = ob_get_clean();
            imagedestroy($canvas);

            if (is_string($jpegBytes) && strlen($jpegBytes) > 0) {
                return [$jpegBytes, 'image/jpeg'];
            }
        } catch (\Throwable $e) {
            Log::debug('AllowancePdfComposer (CTH): optimizeImageForPdf fallback: ' . $e->getMessage());
        }

        return [$rawBytes, $mime];
    }

    protected function convertOfficeBinaryToPdf(string $binary, string $extension): ?string
    {
        if (!$this->canRunCommand()) {
            return null;
        }
        $soffice = $this->findBinary('soffice') ?: $this->findBinary('libreoffice');
        if (!$soffice) {
            return null;
        }

        $workDir = sys_get_temp_dir() . '/sientia_cth_lo_' . Str::random(10);
        $profileDir = $workDir . '/profile';
        @mkdir($profileDir, 0700, true);

        $safeExt = preg_replace('/[^a-z0-9]/i', '', $extension) ?: 'docx';
        $inputFile = $workDir . '/source.' . $safeExt;
        $expectedPdf = $workDir . '/source.pdf';

        try {
            file_put_contents($inputFile, $binary);
            $res = $this->execProcess([
                $soffice,
                '--headless',
                '--nologo',
                '--nofirststartwizard',
                '-env:UserInstallation=file://' . $profileDir,
                '--convert-to',
                'pdf',
                '--outdir',
                $workDir,
                $inputFile,
            ], 45, ['HOME' => $workDir]);

            if ($res['code'] === 0 && is_file($expectedPdf) && filesize($expectedPdf) > 0) {
                $pdfBytes = (string) file_get_contents($expectedPdf);
                if (str_contains(substr($pdfBytes, 0, 1024), '%PDF-')) {
                    return $pdfBytes;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('AllowancePdfComposer (CTH) LibreOffice conversion failed: ' . $e->getMessage());
        } finally {
            $this->cleanupDir($workDir);
        }

        return null;
    }

    protected function mergePdfFiles(array $inputFiles, string $outputFile, string $tmpDir): bool
    {
        if ($this->canRunCommand()) {
            if ($this->runMergeWithCliEngines($inputFiles, $outputFile)) {
                return true;
            }

            if (count($inputFiles) > 2) {
                $accumPath = $tmpDir . '/progressive_0.pdf';
                copy($inputFiles[0], $accumPath);
                $step = 1;
                $mergedCount = 0;

                foreach (array_slice($inputFiles, 1) as $part) {
                    $nextPath = $tmpDir . '/progressive_' . $step++ . '.pdf';
                    if ($this->runMergeWithCliEngines([$accumPath, $part], $nextPath)) {
                        $accumPath = $nextPath;
                        $mergedCount++;
                    } else {
                        Log::warning('AllowancePdfComposer (CTH): fragmento PDF omitido al fusionar', ['part' => basename($part)]);
                    }
                }

                if ($mergedCount > 0 && is_file($accumPath) && filesize($accumPath) > 0) {
                    copy($accumPath, $outputFile);
                    return true;
                }
            }
        }

        if (class_exists(\setasign\Fpdi\Fpdi::class)) {
            try {
                $fpdi = new \setasign\Fpdi\Fpdi();
                $importedParts = 0;
                $failedExternal = [];

                foreach ($inputFiles as $idx => $file) {
                    try {
                        $pageCount = $fpdi->setSourceFile($file);
                        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                            $tplId = $fpdi->importPage($pageNo);
                            $size = $fpdi->getTemplateSize($tplId);
                            $orientation = ($size['width'] > $size['height']) ? 'L' : 'P';
                            $fpdi->AddPage($orientation, [$size['width'], $size['height']]);
                            $fpdi->useTemplate($tplId);
                        }
                        $importedParts++;
                    } catch (\Throwable $inner) {
                        Log::warning('AllowancePdfComposer (CTH) FPDI omitió un archivo: ' . $inner->getMessage(), ['file' => basename($file)]);
                        if ($idx > 0) {
                            $failedExternal[] = basename($file);
                        }
                    }
                }

                if (!empty($failedExternal)) {
                    $noticePdf = Pdf::loadHTML(
                        '<div style="font-family: DejaVu Sans, sans-serif; padding: 24px; border: 2px solid #f59e0b; background: #fffbeb;">'
                        . '<h2 style="margin-top:0; color:#92400e;">Aviso de compatibilidad PDF</h2>'
                        . '<p style="font-size:10pt; color:#78350f;">Algunos archivos PDF adjuntos utilizan compresión PDF 1.5+ y el servidor actual no dispone de utilidades CLI (qpdf/pdftk/gs/pdfunite) ni <code>proc_open</code> habilitado para combinarlos:</p>'
                        . '<ul style="font-size:9pt;">' . implode('', array_map(fn ($f) => '<li>' . e($f) . '</li>', $failedExternal)) . '</ul>'
                        . '<p style="font-size:9pt; color:#78350f;">Descargue los documentos originales directamente desde la ficha de la dieta o instale <code>qpdf</code>/<code>pdftk</code> en el servidor.</p>'
                        . '</div>'
                    )->setPaper('a4', 'portrait')->output();
                    $noticePath = $tmpDir . '/fpdi_notice.pdf';
                    file_put_contents($noticePath, $noticePdf);
                    try {
                        $pc = $fpdi->setSourceFile($noticePath);
                        for ($p = 1; $p <= $pc; $p++) {
                            $t = $fpdi->importPage($p);
                            $s = $fpdi->getTemplateSize($t);
                            $fpdi->AddPage($s['width'] > $s['height'] ? 'L' : 'P', [$s['width'], $s['height']]);
                            $fpdi->useTemplate($t);
                        }
                    } catch (\Throwable) {
                    }
                }

                if ($importedParts > 0) {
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

    protected function runMergeWithCliEngines(array $inputFiles, string $outputFile): bool
    {
        if ($bin = $this->findBinary('qpdf')) {
            $cmd = array_merge([$bin, '--empty', '--pages'], $inputFiles, ['--', $outputFile]);
            $res = $this->execProcess($cmd, 45);
            if (in_array($res['code'], [0, 3], true) && is_file($outputFile) && filesize($outputFile) > 0) {
                return true;
            }
            @unlink($outputFile);
        }

        if ($bin = $this->findBinary('pdftk')) {
            $cmd = array_merge([$bin], $inputFiles, ['cat', 'output', $outputFile]);
            $res = $this->execProcess($cmd, 45);
            if ($res['code'] === 0 && is_file($outputFile) && filesize($outputFile) > 0) {
                return true;
            }
            @unlink($outputFile);
        }

        if ($bin = $this->findBinary('pdfunite')) {
            $cmd = array_merge([$bin], $inputFiles, [$outputFile]);
            $res = $this->execProcess($cmd, 45);
            if ($res['code'] === 0 && is_file($outputFile) && filesize($outputFile) > 0) {
                return true;
            }
            @unlink($outputFile);
        }

        if ($bin = $this->findBinary('mutool')) {
            $cmd = array_merge([$bin, 'merge', '-o', $outputFile], $inputFiles);
            $res = $this->execProcess($cmd, 45);
            if ($res['code'] === 0 && is_file($outputFile) && filesize($outputFile) > 0) {
                return true;
            }
            @unlink($outputFile);
        }

        if ($bin = $this->findBinary('gs')) {
            $cmd = array_merge(
                [$bin, '-dBATCH', '-dNOPAUSE', '-q', '-sDEVICE=pdfwrite', '-sOutputFile=' . $outputFile],
                $inputFiles
            );
            $res = $this->execProcess($cmd, 60);
            if ($res['code'] === 0 && is_file($outputFile) && filesize($outputFile) > 0) {
                return true;
            }
            @unlink($outputFile);
        }

        return false;
    }

    protected function canRunCommand(): bool
    {
        $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
        if (function_exists('proc_open') && !in_array('proc_open', $disabled, true)) {
            return true;
        }
        return function_exists('exec') && !in_array('exec', $disabled, true);
    }

    protected function execProcess(array $cmd, int $timeout = 30, array $env = []): array
    {
        $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
        if (function_exists('proc_open') && !in_array('proc_open', $disabled, true)) {
            try {
                $proc = new Process($cmd, null, !empty($env) ? $env : null);
                $proc->setTimeout($timeout);
                $proc->run();
                return [
                    'code'   => (int) ($proc->getExitCode() ?? 1),
                    'output' => $proc->getOutput() . "\n" . $proc->getErrorOutput(),
                ];
            } catch (\Throwable $e) {
                return ['code' => 1, 'output' => $e->getMessage()];
            }
        }

        if (function_exists('exec') && !in_array('exec', $disabled, true)) {
            $escaped = implode(' ', array_map('escapeshellarg', $cmd));
            if (!empty($env)) {
                $prefix = '';
                foreach ($env as $k => $v) {
                    $prefix .= $k . '=' . escapeshellarg((string) $v) . ' ';
                }
                $escaped = $prefix . $escaped;
            }
            $lines = [];
            $code = 1;
            @exec($escaped . ' 2>&1', $lines, $code);
            return ['code' => (int) $code, 'output' => implode("\n", $lines)];
        }

        return ['code' => 1, 'output' => 'Command execution disabled'];
    }

    protected function findBinary(string $binary): ?string
    {
        foreach (["/usr/bin/{$binary}", "/usr/local/bin/{$binary}", "/bin/{$binary}"] as $candidate) {
            if (@is_executable($candidate)) {
                return $candidate;
            }
        }

        if ($this->canRunCommand()) {
            $res = $this->execProcess(['which', $binary], 5);
            $found = trim((string) strtok($res['output'], "\r\n"));
            if ($res['code'] === 0 && $found !== '' && @is_executable($found)) {
                return $found;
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
            $full = $dir . '/' . $entry;
            if (is_dir($full)) {
                $this->cleanupDir($full);
            } else {
                @unlink($full);
            }
        }
        @rmdir($dir);
    }
}
