<?php

namespace App\Shared\Pdf;

use Dompdf\Options;
use Illuminate\Support\Facades\File;

final class PdfOptions
{
    /** @param array<string, mixed> $attributes */
    public function create(array $attributes = []): Options
    {
        $fonts = storage_path('fonts');
        $temporary = storage_path('framework/pdf-processing');
        File::ensureDirectoryExists($fonts, 0700, true);
        File::ensureDirectoryExists($temporary, 0700, true);

        return new Options([
            ...$attributes,
            'fontDir' => $fonts,
            'fontCache' => $fonts,
            'tempDir' => $temporary,
        ]);
    }
}
