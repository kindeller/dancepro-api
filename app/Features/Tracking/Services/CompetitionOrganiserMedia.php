<?php

namespace App\Features\Tracking\Services;

use App\Features\Media\Services\AdminTopPics;
use App\Features\Publicity\Services\GallerySharing;
use App\Features\Tracking\Models\CompetitionMediaDelivery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompetitionOrganiserMedia
{
    public const LICENCE = "Copyright remains with DancePro Photography & Video. Promotional use must follow your event's booking or licence agreement. Where attribution is required, credit DancePro Photography & Video, www.dancepro.com.au or @DanceProPhoto. Respect performers' privacy. Contact DancePro if permitted use is unclear.\n";

    public function authorize(CompetitionMediaDelivery $delivery): void
    {
        abort_unless($delivery->audience === 'organiser' && $delivery->status === 'sent' && $delivery->expires_at->isFuture() && $delivery->event?->event_type->value === 'competition' && ! $delivery->event->cancelled_at, 404);
    }

    public function files(CompetitionMediaDelivery $delivery): Builder
    {
        $this->authorize($delivery);

        return app(AdminTopPics::class)->files()->where('galleries.scheduling_event_id', $delivery->scheduling_event_id)->whereNotNull('programme_photo_files.storage_disk')->select('programme_photo_files.*')->orderBy('programme_photo_files.id');
    }

    public function link(CompetitionMediaDelivery $delivery, string $action, array $parameters = []): string
    {
        return URL::temporarySignedRoute('competition-organiser.'.$action, $delivery->expires_at, ['delivery' => $delivery] + $parameters);
    }

    public function album(CompetitionMediaDelivery $delivery): array
    {
        return ['delivery' => $delivery, 'event' => $delivery->event, 'photos' => $this->files($delivery)->get()->map(fn ($file) => [
            'name' => $file->file_name, 'image' => $this->link($delivery, 'photo', ['photo' => $file->uuid]), 'download' => $this->link($delivery, 'download', ['photo' => $file->uuid])]),
            'downloadAll' => $this->link($delivery, 'archive'), 'licence' => self::LICENCE];
    }

    public function photo(CompetitionMediaDelivery $delivery, string $uuid, bool $download): StreamedResponse
    {
        $file = $this->files($delivery)->where('programme_photo_files.uuid', $uuid)->firstOrFail();
        $disk = Storage::disk($file->storage_disk);
        abort_unless($disk->exists($file->storage_key), 404);

        if ($download) {
            $this->recordDownload($delivery, 'photo', 1, $file->uuid);
        }

        return $download ? $disk->download($file->storage_key, basename($file->file_name), ['Cache-Control' => 'private, no-store']) : $disk->response($file->storage_key, null, ['Cache-Control' => 'private, no-store']);
    }

    public function qr(CompetitionMediaDelivery $delivery): Response
    {
        $this->authorize($delivery);

        return response(app(GallerySharing::class)->qr($delivery->metadata['join']), 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="event-access-qr.png"', 'Cache-Control' => 'private, no-store']);
    }

    public function archive(CompetitionMediaDelivery $delivery): BinaryFileResponse
    {
        $files = $this->files($delivery)->get();
        abort_if($files->isEmpty(), 404);
        $directory = rtrim(config('durable-storage.temporary_directory'), '/').'/organiser-archives';
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $path = tempnam($directory, 'top-pics-');
        $zip = new \ZipArchive;
        $sources = [];
        try {
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Could not prepare the album.');
            }
            $zip->addFromString('README - Media licence.txt', $delivery->event->name."\n\n".self::LICENCE);
            foreach ($files as $file) {
                $stream = Storage::disk($file->storage_disk)->readStream($file->storage_key);
                if (! is_resource($stream)) {
                    throw new \RuntimeException('A selected photo is unavailable.');
                }
                $source = tempnam($directory, 'photo-');
                $sources[] = $source;
                $output = fopen($source, 'wb');
                try {
                    if (! is_resource($output) || stream_copy_to_stream($stream, $output) === false) {
                        throw new \RuntimeException('Could not read a selected photo.');
                    }
                } finally {
                    fclose($stream);
                    if (is_resource($output)) {
                        fclose($output);
                    }
                }
                $name = $file->uuid.'-'.basename($file->file_name);
                if (! $zip->addFile($source, $name)) {
                    throw new \RuntimeException('Could not add a selected photo.');
                }
            }
            if (! $zip->close()) {
                throw new \RuntimeException('Could not finish the album.');
            }
            foreach ($sources as $source) {
                unlink($source);
            }
            $sources = [];

            $this->recordDownload($delivery, 'album', $files->count());

            return response()->download($path, Str::slug($delivery->event->name).'-top-pics.zip', ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            $zip->close();
            foreach ($sources as $source) {
                if (file_exists($source)) {
                    unlink($source);
                }
            }
            if (file_exists($path)) {
                unlink($path);
            }
            throw $exception;
        }
    }

    private function recordDownload(CompetitionMediaDelivery $delivery, string $kind, int $fileCount, ?string $photoUuid = null): void
    {
        DB::transaction(function () use ($delivery, $kind, $fileCount, $photoUuid): void {
            $locked = CompetitionMediaDelivery::whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            $metadata = $locked->metadata;
            $metadata['top_pics_downloads'] = [
                'count' => (int) ($metadata['top_pics_downloads']['count'] ?? 0) + 1,
                'last_at' => now()->toIso8601String(), 'last_kind' => $kind,
                'last_file_count' => $fileCount, 'last_photo_uuid' => $photoUuid,
            ];
            $locked->update(['metadata' => $metadata]);
        });
    }
}
