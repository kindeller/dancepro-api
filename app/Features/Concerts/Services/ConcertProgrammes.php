<?php

namespace App\Features\Concerts\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Operations\Services\OperationsFileStorage;
use App\Features\Programmes\Models\Programme;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConcertProgrammes
{
    public function __construct(private readonly OperationsFileStorage $files) {}

    public function source(Concert $concert): ?array
    {
        $item = $concert->bookingItem;
        $event = $item?->schedulingEvent;
        if (! $event || $event->cancelled_at || $item->cancelled_at) {
            return null;
        }
        $current = $event->studioFiles()->where('kind', 'programme')->where('is_current', true)->latest('id')->first();
        if ($current && (! $current->isAvailable() || $current->status === 'needs_conversion')) {
            return null;
        }
        $programme = Programme::where('scheduling_event_id', $event->id)->with('source')->first();
        $source = $programme?->source;
        if ($source && $source->programme_id === $programme->id) {
            $file = $this->file($source->disk, $source->path, $source->name, 'programme-sources/'.$programme->uuid.'/');
            if ($file) {
                return $file;
            }
        }
        if ($current && ($current->mime_type === 'application/pdf' || strtolower(pathinfo($current->original_name, PATHINFO_EXTENSION)) === 'pdf')) {
            $file = $this->file($current->disk, $current->storage_key, $current->original_name, 'studio-event-files/'.$event->uuid.'/programme/');
            if ($file) {
                return $file;
            }
        }
        if ($item->programme_path && ($item->programme_mime === 'application/pdf' || strtolower(pathinfo($item->programme_path, PATHINFO_EXTENSION)) === 'pdf')) {
            return $this->file($this->files->diskName(), $item->programme_path, $item->programme_name ?: 'Concert programme.pdf', 'operations/event-programmes/'.$item->uuid.'/');
        }

        return null;
    }

    public function authorize(Request $request, Concert $concert, ConcertAccessSession $access): void
    {
        if (Gate::allows('manageConcerts')) {
            return;
        }
        if ($concert->isPubliclyAvailable()) {
            abort_unless($access->allows($request, $concert), 403);

            return;
        }
        Gate::authorize('manageConcerts');
    }

    public function response(array $source): StreamedResponse
    {
        return Storage::disk($source['disk'])->response($source['path'], $source['name'], [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    private function file(string $disk, string $path, string $name, string $prefix): ?array
    {
        if ($disk !== $this->files->diskName() || ! str_starts_with($path, $prefix)
            || str_contains($path, '..') || str_contains($path, '\\') || ! Storage::disk($disk)->exists($path)) {
            return null;
        }

        return ['disk' => $disk, 'path' => $path, 'name' => basename($name)];
    }
}
