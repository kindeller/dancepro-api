<?php

namespace App\Features\Website\Actions;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Website\Models\WebsiteBiography;
use App\Features\Website\Models\WebsitePage;
use Illuminate\Validation\ValidationException;

class LinkWebsiteCrewBiography
{
    /** Called inside the biography transaction, after the crew source has been checked. */
    public function execute(CrewProfile $crew, string $cardHash): array
    {
        if (! empty($crew->websiteBiography?->draft['source_card_name'])) {
            throw ValidationException::withMessages(['about_card' => 'This crew profile already has a linked supplied biography. Edit its existing biography instead.']);
        }
        $page = WebsitePage::where('slug', 'about')->lockForUpdate()->firstOrFail();
        $card = collect($page->published['sections'] ?? [])->first(fn ($section) => ($section['kind'] ?? '') === 'crew_bio' && hash_equals($this->hash($section), $cardHash));
        if (! $card) {
            throw ValidationException::withMessages(['about_card' => 'This supplied biography changed or has already been linked. Reload before linking it.']);
        }
        if (WebsiteBiography::whereKeyNot($crew->websiteBiography?->id ?? 0)->where('draft->source_card_name', $card['title'])->exists()) {
            throw ValidationException::withMessages(['about_card' => 'This biography is already linked to another crew profile.']);
        }
        foreach ($page->draft['sections'] ?? [] as $section) {
            if (($section['kind'] ?? '') === 'crew_bio' && $section['title'] === $card['title'] && ! hash_equals($this->hash($section), $cardHash)) {
                throw ValidationException::withMessages(['about_card' => 'The About draft has different edits for this biography. Review and publish those edits before linking it.']);
            }
        }
        foreach (['draft', 'published'] as $field) {
            if ($page->$field === null) {
                continue;
            }
            $content = $page->$field;
            $content['sections'] = collect($content['sections'] ?? [])->reject(fn ($section) => ($section['kind'] ?? '') === 'crew_bio' && hash_equals($this->hash($section), $cardHash))->values()->all();
            $page->$field = $content;
        }
        $page->save();

        return ['name' => $card['title'], 'role' => $card['role'] ?? '', 'body' => $card['body'] ?? '', 'photo' => $card['photo'] ?? null, 'image' => null, 'source_card_name' => $card['title']];
    }

    public function available(): array
    {
        return collect(WebsitePage::where('slug', 'about')->first()?->published['sections'] ?? [])
            ->filter(fn ($section) => ($section['kind'] ?? '') === 'crew_bio')
            ->map(fn ($section) => [...$section, 'hash' => $this->hash($section)])->values()->all();
    }

    private function hash(array $section): string
    {
        ksort($section);

        return hash('sha256', json_encode($section, JSON_THROW_ON_ERROR));
    }
}
