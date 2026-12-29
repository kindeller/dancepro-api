<?php

namespace App\Features\Website\Services;

use Illuminate\Support\Facades\DB;

class MyGalleryReferences
{
    public function apply(bool $revert = false): void
    {
        $replacements = [
            'My Purchases' => 'My Gallery',
            'use the Photos and Videos filters to find purchased media, then open an event or routine to download available files.' => 'use the All, Photos and Videos filters to find purchased media, expand a studio or competition, then open an event or routine album to view and download available files.',
            'Concert videos supplied through your studio are accessed from your added concert in My Events.' => 'Concert videos supplied through your studio also appear in My Gallery after you add their access code. Open the studio, then the event album; the Videos filter goes straight to streaming and downloads.',
            'choose Photos or Videos and open the event or routine.' => 'choose All, Photos or Videos and open the event or routine.',
        ];
        if ($revert) {
            $replacements = array_reverse(array_flip($replacements), true);
        }
        // Rename just the navigation wording inside published copy and editable drafts.
        // Historical sent messages and receipts remain historical records.
        DB::transaction(function () use ($replacements): void {
            foreach ([
                'customer_help_articles' => ['title', 'summary', 'body', 'draft'],
                'website_pages' => ['draft', 'published'],
                'concert_tracker_email_templates' => ['subject', 'body'],
                'media_commerce_settings' => ['settings'],
            ] as $table => $columns) {
                DB::table($table)->orderBy('id')->chunkById(100, function ($rows) use ($table, $columns, $replacements): void {
                    foreach ($rows as $row) {
                        $changes = [];
                        foreach ($columns as $column) {
                            if (is_string($row->$column)) {
                                $updated = str_replace(array_keys($replacements), array_values($replacements), $row->$column);
                                if ($updated !== $row->$column) {
                                    $changes[$column] = $updated;
                                }
                            }
                        }
                        if ($changes) {
                            DB::table($table)->where('id', $row->id)->update($changes);
                        }
                    }
                });
            }
        });
    }
}
