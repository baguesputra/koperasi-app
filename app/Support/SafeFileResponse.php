<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SafeFileResponse
{
    /** @var list<string> */
    private const INLINE_ALLOWLIST = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    /**
     * Serve file privat dari disk local secara aman (anti stored-XSS MIME sniffing).
     */
    public static function sendPrivateFile(
        ?string $path,
        ?string $namaAsli = null,
        ?string $storedMime = null,
        string $notFoundMessage = 'File tidak ditemukan.',
    ): BinaryFileResponse {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404, $notFoundMessage);
        }

        $disk = Storage::disk('local');
        $fullPath = $disk->path($path);
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) ($namaAsli ?: basename($path)));
        if ($safeName === '' || $safeName === null) {
            $safeName = 'dokumen';
        }

        $detectedMime = $disk->mimeType($path) ?: $storedMime;
        $isSafeInline = is_string($detectedMime) && in_array(strtolower($detectedMime), self::INLINE_ALLOWLIST, true);

        $contentType = $isSafeInline ? strtolower($detectedMime) : 'application/octet-stream';
        $disposition = ($isSafeInline ? 'inline' : 'attachment').'; filename="'.$safeName.'"';

        return response()->file($fullPath, [
            'Content-Type' => $contentType,
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
