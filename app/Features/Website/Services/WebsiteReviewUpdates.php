<?php

namespace App\Features\Website\Services;

use App\Features\Customers\Models\CustomerHelpArticle;
use App\Features\Website\Models\WebsitePage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WebsiteReviewUpdates
{
    public function apply(bool $revert = false, string $resource = 'content/website-review-2026-10-02.json'): array
    {
        $changes = json_decode(file_get_contents(resource_path($resource)), true, flags: JSON_THROW_ON_ERROR);
        $skipped = [];
        DB::transaction(function () use ($changes, $revert, &$skipped) {
            foreach ($changes['pages'] as $slug => $operations) {
                $page = WebsitePage::where('slug', $slug)->lockForUpdate()->first();
                if (! $page) {
                    continue;
                }
                foreach (['draft', 'published'] as $version) {
                    if ($page->$version === null) {
                        continue;
                    }
                    $content = $page->$version;
                    foreach ($operations as $operation) {
                        $from = $operation[$revert ? 'after' : 'before'];
                        $to = $operation[$revert ? 'before' : 'after'];
                        $field = $operation['field'];
                        if (isset($operation['section'])) {
                            $title = $operation['section'];
                            $newTitle = $operation['new_section'];
                            foreach ($content['sections'] ?? [] as $index => $section) {
                                if (in_array($section['title'], [$title, $newTitle], true)) {
                                    if (($section[$field] ?? null) === $from) {
                                        $content['sections'][$index][$field] = $to;
                                    } elseif (($section[$field] ?? null) !== $to) {
                                        $skipped[] = "$slug/$version/$title/$field";
                                    }
                                }
                            }
                        } elseif (($content[$field] ?? null) === $from) {
                            $content[$field] = $to;
                        } elseif (($content[$field] ?? null) !== $to) {
                            $skipped[] = "$slug/$version/$field";
                        }
                    }
                    $page->$version = $content;
                }
                $page->save();
            }
            foreach ($changes['help'] as $change) {
                $article = CustomerHelpArticle::where('slug', $change['slug'])->lockForUpdate()->first();
                if (! $article) {
                    continue;
                }
                $from = $change[$revert ? 'after' : 'before'];
                $to = $change[$revert ? 'before' : 'after'];
                foreach (['title', 'summary', 'body', 'keywords'] as $field) {
                    if (! array_key_exists($field, $from) || ! array_key_exists($field, $to) || $from[$field] === $to[$field]) {
                        continue;
                    }
                    if ($from[$field] === $article->$field) {
                        $article->$field = $to[$field];
                    } elseif ($to[$field] !== $article->$field) {
                        $skipped[] = $change['slug'].'/published/'.$field;
                    }
                    $draft = $article->draft;
                    if ($draft !== null && ($draft[$field] ?? null) === $from[$field]) {
                        $draft[$field] = $to[$field];
                        $article->draft = $draft;
                    }
                }
                $article->save();
            }
            foreach ($changes['new_help'] as $content) {
                if (! $revert) {
                    CustomerHelpArticle::firstOrCreate(['slug' => $content['slug']], ['uuid' => (string) Str::uuid(), ...$content, 'is_published' => true]);
                } else {
                    $article = CustomerHelpArticle::where('slug', $content['slug'])->first();
                    if ($article && $article->draft === null && $article->only(array_keys($content)) == $content) {
                        $article->update(['is_published' => false]);
                    }
                }
            }
        });

        return array_values(array_unique($skipped));
    }
}
