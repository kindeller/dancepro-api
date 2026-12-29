<?php

namespace App\Features\Tracking\Services;

use App\Features\Concerts\Models\ConcertDirectorReview;
use App\Features\Concerts\Services\ConcertStoredFiles;
use App\Features\Media\Models\MediaAsset;
use App\Features\Programmes\Models\ConcertVideoBatch;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\StudioEventFile;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ConcertStudioDelivery
{
    public function filename(StudioEventFile $file, bool $keepNames, array $fields): string
    {
        $name = trim($fields['name'] ?? '');
        $extension = pathinfo($file->original_name, PATHINFO_EXTENSION);
        $name = $name === '' ? $file->original_name : $name.'.'.$extension;
        $prefix = $keepNames ? '' : rtrim(trim($fields['prefix'] ?? ''), '.');

        return $prefix === '' ? $name : $prefix.'. '.$name;
    }

    public function save(SchedulingEvent $event, User $actor, string $uuid, bool $keepNames, array $input): void
    {
        DB::transaction(function () use ($event, $actor, $uuid, $keepNames, $input): void {
            SchedulingEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $batch = ConcertVideoBatch::where('scheduling_event_id', $event->id)->latest('id')->lockForUpdate()->firstOrFail();
            abort_unless($batch->uuid === $uuid, 409, 'The concert upload queue changed. Reload before saving.');
            abort_unless($batch->completed_at, 422, 'Finish uploading the concert videos before saving studio files.');
            abort_if(ConcertDirectorReview::where('scheduling_event_id', $event->id)->where('released_batch_id', $batch->id)->whereNotNull('released_at')->exists(), 422, 'This concert has been released. Start a new concert upload queue to change its files.');
            $this->prepare($event, $batch, $actor, $keepNames, $input);
        });
    }

    public function prepare(SchedulingEvent $event, ConcertVideoBatch $batch, User $actor, bool $keepNames = true, array $input = [], bool $strict = true): void
    {
        $files = $event->studioFiles()->where('kind', 'studio_video')->where('is_current', true)->get();
        $unknown = array_diff(array_keys($input), $files->pluck('uuid')->all());
        if ($unknown) {
            throw ValidationException::withMessages(['studio_files' => 'The studio file list changed. Reload before saving.']);
        }
        $previous = $batch->studio_delivery['files'] ?? [];
        $collection = $batch->files()->with('asset')->first()?->asset?->collection;
        abort_unless($collection, 422, 'Finish uploading the concert videos first.');
        $result = [];
        $names = $batch->files()->pluck('original_filename')->map(fn ($name) => mb_strtolower($name))->all();
        foreach ($files as $file) {
            if (! $file->isAvailable() || $file->status !== 'approved') {
                continue;
            }
            // Original files are delivered without transcoding. Non-MP4 submissions need conversion first.
            if (strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)) !== 'mp4' || $file->mime_type !== 'video/mp4') {
                if (! $strict) {
                    continue;
                }
                throw ValidationException::withMessages(['studio_files' => $file->original_name.' must be supplied as an MP4 video before it can be included.']);
            }
            try {
                app(ConcertStoredFiles::class)->ensureAllowed($file->disk);
            } catch (HttpException $exception) {
                if (! $strict) {
                    continue;
                }
                throw ValidationException::withMessages(['studio_files' => $file->original_name.' needs private storage configured for concert delivery.']);
            }
            if (! Storage::disk($file->disk)->exists($file->storage_key)) {
                if (! $strict) {
                    continue;
                }
                throw ValidationException::withMessages(['studio_files' => $file->original_name.' is not available in storage.']);
            }
            $fields = $input[$file->uuid] ?? [];
            $name = $this->filename($file, $keepNames, $fields);
            if (mb_strlen($name) > 255 || in_array(mb_strtolower($name), $names, true)) {
                if (! $strict) {
                    continue;
                }
                throw ValidationException::withMessages(['studio_files' => 'Each concert video needs a unique filename of no more than 255 characters.']);
            }
            $names[] = mb_strtolower($name);
            $asset = $collection->assets()->whereKey($previous[$file->uuid]['asset_id'] ?? 0)->first();
            $values = ['media_type' => 'video', 'storage_disk' => $file->disk, 'storage_key' => $file->storage_key,
                'original_filename' => $name, 'display_name' => $name, 'status' => 'available', 'is_visible' => false,
                'size_bytes' => $file->size_bytes, 'mime_type' => $file->mime_type, 'extension' => 'mp4',
                'verified_at' => $file->reviewed_at ?? $file->uploaded_at, 'created_by_user_id' => $actor->id,
                'metadata' => ['studio_event_file_uuid' => $file->uuid, 'concert_video_batch_uuid' => $batch->uuid]];
            if ($asset) {
                $asset->update($values);
            } else {
                $asset = $collection->assets()->create($values);
            }
            $result[$file->uuid] = ['asset_id' => $asset->id, 'name' => trim($fields['name'] ?? ''),
                'prefix' => $keepNames ? '' : rtrim(trim($fields['prefix'] ?? ''), '.'),
                'user_id' => $actor->id, 'confirmed_at' => now()->toIso8601String()];
        }
        $batch->update(['studio_delivery' => ['keep_original_names' => $keepNames, 'files' => $result]]);
        $delivery = $this->files($batch)->merge($batch->files()->with('asset')->get())
            ->sort(fn ($a, $b) => strnatcasecmp($a->original_filename, $b->original_filename))->values();
        foreach ($delivery as $index => $file) {
            $file->asset?->update(['sort_order' => $index]);
        }
    }

    public function files(?ConcertVideoBatch $batch): Collection
    {
        if (! $batch) {
            return collect();
        }
        $settings = $batch->studio_delivery['files'] ?? [];
        $assets = MediaAsset::whereIn('id', array_column($settings, 'asset_id'))->get()->keyBy('id');
        $current = StudioEventFile::where('scheduling_event_id', $batch->scheduling_event_id)
            ->where('kind', 'studio_video')->where('is_current', true)->where('status', 'approved')->available()->pluck('uuid')->all();

        return collect($settings)->filter(fn ($fields, $uuid) => in_array($uuid, $current, true))
            ->map(function ($fields, $uuid) use ($assets) {
                $asset = $assets->get($fields['asset_id']);

                return $asset ? (object) ['uuid' => $uuid, 'media_asset_id' => $asset->id, 'asset' => $asset,
                    'original_filename' => $asset->original_filename, 'storage_disk' => $asset->storage_disk,
                    'storage_key' => $asset->storage_key, 'verified_at' => $asset->verified_at] : null;
            })->filter()->values();
    }
}
