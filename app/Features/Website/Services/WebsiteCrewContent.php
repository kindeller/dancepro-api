<?php

namespace App\Features\Website\Services;

use App\Features\Website\Models\WebsiteBiography;
use App\Features\Website\Models\WebsitePage;

class WebsiteCrewContent
{
    public function sections(): array
    {
        return json_decode(file_get_contents(resource_path('content/website-crew-bios-2026.json')), true, flags: JSON_THROW_ON_ERROR)['sections'];
    }

    public function apply(): void
    {
        $page = WebsitePage::where('slug', 'about')->firstOrFail();
        foreach (['draft', 'published'] as $field) {
            if ($page->$field === null) {
                continue;
            }
            $content = $page->$field;
            $sections = $content['sections'] ?? [];
            foreach ($sections as &$section) {
                if (isset($section['body'])) {
                    $section['body'] = str_replace(' Individual biographies are reviewed before they are published here.', '', $section['body']);
                }
                if (($section['kind'] ?? '') === 'crew_placeholder' && ($section['visible'] ?? true)) {
                    $section['visible'] = false;
                    $section['hidden_by_crew_import'] = true;
                }
            }
            unset($section);
            foreach ($this->sections() as $bio) {
                if (WebsiteBiography::where('draft->source_card_name', $bio['title'])->exists()) {
                    continue;
                }
                // Re-running the import must preserve subsequent editorial changes.
                $exists = collect($sections)->contains(fn ($section) => ($section['kind'] ?? '') === 'crew_bio' && strcasecmp($section['title'], $bio['title']) === 0);
                if (! $exists) {
                    $sections[] = $bio;
                }
            }
            $page->$field = [...$content, 'sections' => $sections];
        }
        $page->save();
    }

    public function rollback(): void
    {
        $page = WebsitePage::where('slug', 'about')->first();
        if (! $page) {
            return;
        }
        foreach (['draft', 'published'] as $field) {
            if ($page->$field === null) {
                continue;
            }
            $content = $page->$field;
            $sections = collect($content['sections'] ?? [])->reject(fn ($section) => in_array($section, $this->sections()))->map(function ($section) {
                if ($section['hidden_by_crew_import'] ?? false) {
                    $section['visible'] = true;
                    unset($section['hidden_by_crew_import']);
                }

                return $section;
            })->values()->all();
            $page->$field = [...$content, 'sections' => $sections];
        }
        $page->save();
    }
}
