<?php

namespace App\Features\Programmes\Services;

use App\Features\Media\Models\MediaCollection;
use App\Features\Programmes\Models\CompetitionProgrammeTitle;
use App\Features\Programmes\Models\Programme;
use App\Models\User;

class CompetitionProgrammeTitles
{
    public function apply(int $programmeId, array $nodes): array
    {
        $titles = CompetitionProgrammeTitle::where('programme_id', $programmeId)->pluck('title', 'node_uuid');

        return array_map(function ($node) use ($titles) {
            if ($titles->has($node['uuid'])) {
                $node['title'] = $titles[$node['uuid']];
                if (isset($node['folder_title'])) {
                    $node['folder_title'] = $titles[$node['uuid']];
                }
            }

            return $node;
        }, $nodes);
    }

    // The caller locks the event transaction, keeping cross-role corrections serial.
    public function accept(Programme $programme, User $actor, array $node, string $title): void
    {
        $record = CompetitionProgrammeTitle::firstOrNew(['programme_id' => $programme->id, 'node_uuid' => $node['uuid']]);
        $previous = array_values(array_unique(array_merge($record->previous_titles ?? [], [$record->title ?? $node['title']])));
        $record->fill(['title' => $title, 'previous_titles' => $previous, 'updated_by_user_id' => $actor->id])->save();
        if ($node['kind'] === 'item') {
            $number = preg_replace_callback('/^([0-9]+)(.*)$/', fn ($match) => str_pad(ltrim($match[1], '0') ?: '0', 2, '0', STR_PAD_LEFT).$match[2], $node['number'] ?? '');
            MediaCollection::where('competition_id', $programme->scheduling_event_id)->where('metadata->item_uuid', $node['uuid'])
                ->update(['name' => trim($number.' '.$title)]);
        }

        // Keep the editable programme consistent without replacing its approved revision.
        $draft = $programme->nodes()->where('uuid', $node['uuid'])->first();
        if ($draft) {
            $data = $draft->data;
            $data['title'] = $title;
            if (isset($data['folder_title'])) {
                $data['folder_title'] = $title;
            }
            $draft->update(['data' => $data]);
            $programme->increment('draft_version');
            $programme->update(['updated_by_user_id' => $actor->id]);
        }
    }
}
