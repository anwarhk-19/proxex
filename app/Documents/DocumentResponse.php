<?php

namespace App\Documents;

use App\Enums\DocumentFormat;
use App\Models\PrintFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sends a decrypted document to a page that is already allowed to show it. Callers must authorize first. */
class DocumentResponse
{
    public function __construct(private readonly DocumentVault $vault) {}

    public function for(PrintFile $file): StreamedResponse
    {
        $chunks = $this->vault->stream((string) $file->storage_key, (string) $file->encryption_key);
        // Opens the file and checks its first part now, so a problem is an error page and not half a document.
        $chunks->current();

        return response()->stream(function () use ($chunks): void {
            foreach ($chunks as $chunk) {
                echo $chunk;
                flush();
            }
        }, 200, [
            'Content-Type' => match ($file->format) {
                DocumentFormat::Pdf => 'application/pdf',
                DocumentFormat::Jpg => 'image/jpeg',
                DocumentFormat::Png => 'image/png',
            },
            'Content-Length' => (string) $file->size_bytes,
            'Cache-Control' => 'no-store, private',
            // No file name: it would end up in download lists and proxy logs.
            'Content-Disposition' => 'inline',
            'Content-Security-Policy' => "default-src 'none'; sandbox; frame-ancestors 'none'",
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
