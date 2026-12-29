@include('admin.tracking._phase-styles')
@php
    if (($bar['event'] ?? null) && auth()->user()?->can('manageScheduling')) {
        $bar = array_replace($bar, app(\App\Features\Tracking\Services\TrackerWorkspace::class)->navigation($bar['event'], $bar['definition']['key']));
    }
    $taskComplete = $bar['status']['key'] === 'complete';
    $completedAt = $taskComplete ? ($bar['status']['completedAt'] ?? $bar['task']->completed_at) : null;
@endphp
@once
@push('styles')
<style>
.tracker-bar{position:relative;background:#fff;border:1px solid var(--line);border-top:3px solid var(--tracker-booking);width:100%;min-width:0;border-radius:10px;padding:10px 12px;margin-bottom:16px}
.tracker-bar.phase-booking{border-top-color:var(--tracker-booking)}.tracker-bar.phase-preparation{border-top-color:var(--tracker-preparation)}.tracker-bar.phase-editing{border-top-color:var(--tracker-editing)}.tracker-bar.phase-completion{border-top-color:var(--tracker-completion)}
.tracker-task-navigation{display:flex;flex-wrap:wrap;gap:12px;margin-bottom:6px;font-size:12px}.tracker-task-tabs{flex-wrap:nowrap;overflow-x:auto;max-width:100%;padding-bottom:3px}.tracker-task-tabs a{flex:0 0 auto;font-size:12px;padding:6px 10px}.tracker-task-guide{margin-top:6px}.tracker-task-guide summary{cursor:pointer;font-weight:600;color:var(--brand-strong);font-size:12px}.tracker-task-guide p,.tracker-task-guide li{font-size:14px;line-height:1.5}.tracker-task-guide ol{padding-left:22px}.tracker-bar-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:6px}.tracker-bar-heading strong{font-size:16px}.tracker-bar-heading small{color:var(--muted);margin-left:10px;font-size:12px}
.tracker-bar-boxes{display:grid;grid-template-columns:1.4fr 1fr 1fr 1fr;gap:6px}.tracker-bar .tracker-bar-box{display:flex;flex-direction:column;justify-content:center;gap:2px;min-height:48px;min-width:0;width:100%;padding:5px 8px;color:var(--ink);background:var(--soft);border:1px solid var(--line);border-radius:6px;text-align:left;white-space:normal}.tracker-bar-box span{font-size:10px;color:var(--muted)}.tracker-bar-box strong{font-size:13px;overflow-wrap:anywhere}.tracker-bar-box small{font-size:10px;font-weight:500}.tracker-bar .tracker-bar-status{background:#eaf6fc;border-color:#9bcfe4;color:#076b94}.tracker-bar .tracker-bar-status.complete{background:var(--mint);border-color:#96d7ad;color:var(--ok)}.tracker-bar .tracker-bar-status.roster{background:var(--soft);color:var(--brand-strong)}.tracker-bar-status.near-due,.tracker-bar .tracker-bar-status.waiting,.tracker-bar .tracker-bar-status.in_progress{background:var(--notice);border-color:#e8c572;color:var(--warn)}.tracker-bar .tracker-bar-status.overdue{background:#fee2e2;border-color:#e4a0a9;color:var(--danger)}.tracker-bar .tracker-bar-status.not_required{background:var(--paper);color:var(--muted)}.tracker-bar .tracker-bar-overdue{color:var(--danger);border-color:#e4a0a9;background:#fff4f5}.tracker-bar-box:hover{filter:brightness(.97)}.tracker-bar-box:focus-visible{outline:3px solid #009fd4;outline-offset:2px}
.tracker-bar-dialog{border:1px solid var(--line);border-radius:12px;width:min(560px,calc(100vw - 32px));max-height:85vh;padding:22px;color:var(--ink);box-shadow:0 20px 60px #0004}.tracker-bar-dialog::backdrop{background:#07162099}.tracker-bar-dialog header{display:flex;align-items:center;justify-content:space-between;gap:12px}.tracker-bar-dialog h2{margin:0}.tracker-bar-dialog form{display:grid;gap:16px;margin-top:18px}.tracker-bar-dialog footer{display:flex;justify-content:flex-end;gap:10px}.tracker-bar-dialog label{display:grid;gap:6px}.tracker-bar-dialog textarea{min-height:100px}.tracker-bar-note{border-top:1px solid var(--line);padding:12px 0}.tracker-bar-note p{white-space:pre-wrap;overflow-wrap:anywhere;margin:8px 0}.tracker-bar-notes{max-height:240px;overflow:auto;margin-top:18px}.tracker-bar-dialog select,.tracker-bar-dialog input:not([type=checkbox]){width:100%}.tracker-bar-dialog label.choice{display:flex;align-items:center;gap:10px;margin:10px 0}.tracker-bar-dialog label.choice input[type=checkbox]{width:18px;min-width:18px;height:18px;min-height:18px;flex:0 0 18px;margin:0;padding:0}.tracker-bar-dialog label.choice span{min-width:0}
.tracker-phase-navigation{display:flex;gap:12px;overflow-x:auto;margin:0 0 5px}.tracker-phase-navigation a{font-size:11px;white-space:nowrap;padding:3px 0;color:var(--muted)}.tracker-phase-navigation a[aria-current]{color:var(--brand-strong);font-weight:600;border-bottom:2px solid var(--brand)}
.tracker-bar .tracker-status-help{padding:0;min-height:0;background:none;border:0;box-shadow:none;color:inherit;font-size:11px;text-decoration:underline;text-align:left}.tracker-current-progress{font-size:12px;line-height:1.4;margin:6px 0}.tracker-workspace-links{font-size:12px;margin:6px 0}.tracker-confirmation{font-size:12px;margin:6px 0}.tracker-task-controls{margin-top:3px}.tracker-task-controls>summary{display:flex;align-items:center;gap:12px;cursor:pointer;font-size:12px;color:var(--brand-strong);list-style:none}.tracker-task-controls>summary::after{content:"▸";margin-left:auto}.tracker-task-controls[open]>summary::after{content:"▾"}.tracker-control-status{font-weight:600;padding:3px 7px;border-radius:4px;background:#eaf6fc;color:#076b94}.tracker-control-status.complete{background:var(--mint);color:var(--ok)}.tracker-control-status.waiting,.tracker-control-status.in_progress,.tracker-control-status.near-due{background:var(--notice);color:var(--warn)}.tracker-control-status.overdue{background:#fee2e2;color:var(--danger)}.tracker-control-status.not_required{background:var(--paper);color:var(--muted)}.tracker-task-controls[open]>summary{margin-bottom:7px}.tracker-bar-footer{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}.tracker-bar-footer .tracker-task-guide{flex:1}.tracker-bar-footer .tracker-workspace-links{flex:0 0 auto}
@media(max-width:760px){.tracker-bar{padding:8px}.tracker-bar-heading strong{font-size:14px}.tracker-bar-heading small{display:block;margin:2px 0 0}.tracker-bar-boxes{grid-template-columns:1fr 1fr}.tracker-bar .tracker-bar-box{min-height:44px;padding:4px 7px}.tracker-bar-footer{flex-wrap:wrap}.tracker-task-navigation{gap:8px}.tracker-task-tabs a{padding:5px 8px}.tracker-current-progress{font-size:11px}}
</style>
@endpush
@endonce
<section class="tracker-bar phase-{{ $bar['definition']['phase'] }}" aria-label="Tracker task controls" @if($bar['refreshUrl'] ?? null) data-status-url="{{ $bar['refreshUrl'] }}" @endif>
    <nav class="tracker-task-navigation" aria-label="Task navigation">
        <a href="{{ $bar['returnUrl'] }}" data-tracker-return>{{ $bar['returnLabel'] ?? '← Back to event tracker' }}</a>
        @if($bar['eventUrl'] ?? null)<a href="{{ $bar['eventUrl'] }}">Event details</a>@endif
        @if($bar['refreshUrl'] ?? null)<button type="button" class="tracker-status-help" data-tracker-refresh>Refresh status</button>@endif
    </nav>
    <div class="tracker-bar-heading"><div><strong>{{ $bar['definition']['numbered_label'] }}</strong><small>{{ $bar['context'] }}</small></div></div>
    @if($bar['phaseLinks'] ?? [])
        <nav class="tracker-phase-navigation" aria-label="Task phases">
            @foreach($bar['phaseLinks'] as $phaseLink)<a href="{{ $phaseLink['url'] }}" @if($phaseLink['current']) aria-current="true" @endif>{{ $phaseLink['label'] }}</a>@endforeach
        </nav>
    @endif
    @if($bar['taskLinks'] ?? [])
        <nav class="tracker-task-navigation tracker-task-tabs" aria-label="{{ $bar['navigationLabel'] ?? 'Competition tasks' }}">
            @foreach($bar['taskLinks'] as $taskLink)
                <a class="button {{ $taskLink['current'] ? '' : 'secondary' }}" href="{{ $taskLink['url'] }}" @if($taskLink['current']) aria-current="page" @endif>{{ $taskLink['label'] }}</a>
            @endforeach
        </nav>
    @endif
    <details class="tracker-task-controls">
        <summary><span class="tracker-control-status {{ $bar['statusTone'] ?? $bar['status']['key'] }}">{{ $bar['status']['label'] }}</span><span>Task controls &amp; next steps</span></summary>
        @if($bar['confirmationUrl'] ?? null)<p class="tracker-confirmation"><a href="{{ $bar['confirmationUrl'] }}">Confirmation: {{ $bar['confirmationState'] ?? 'Not sent' }} · View template &amp; delivery history →</a></p>@endif
        <div class="tracker-bar-boxes">
            @if($bar['automaticOnly'] ?? false)
            <div class="tracker-bar-box tracker-bar-status {{ $bar['statusTone'] ?? $bar['status']['key'] }}"><span>Status</span><strong>{{ $bar['status']['label'] }}</strong><small>{{ $bar['statusCaption'] ?? 'Automatic from source records' }}</small>@unless(in_array('status', $bar['lockedPanels'] ?? []))<button type="button" class="tracker-status-help" data-tracker-dialog="tracker-status">Why this status?</button>@endunless</div>
            @else
            <button type="button" class="tracker-bar-box tracker-bar-status {{ $bar['statusTone'] ?? $bar['status']['key'] }}" @disabled(in_array('status', $bar['lockedPanels'] ?? [])) data-tracker-dialog="tracker-status"><span>Status</span><strong>{{ $bar['status']['label'] }}</strong><small>{{ $bar['statusCaption'] ?? 'Click to update status' }}</small></button>
            @endif
            @if($taskComplete)
            <div class="tracker-bar-box"><span>Completed on</span><strong>{{ $completedAt?->format('j M Y') ?? 'Not recorded' }}</strong><small>{{ $completedAt?->format('g:i a') ?? 'Completion date unavailable' }}</small></div>
            @else
            <button type="button" @class(['tracker-bar-box', 'tracker-bar-overdue' => $bar['overdue']]) @disabled(in_array('due', $bar['lockedPanels'] ?? [])) data-tracker-dialog="tracker-due"><span>Due date</span><strong>{{ $bar['dueDate']?->format('j M Y') ?? 'No deadline' }}</strong><small>{{ in_array('due', $bar['lockedPanels'] ?? []) ? 'Set by admin' : 'Click to change' }}</small></button>
            @endif
            <button type="button" class="tracker-bar-box" @disabled(in_array('assignment', $bar['lockedPanels'] ?? [])) data-tracker-dialog="tracker-assignment"><span>{{ $bar['assignmentLabel'] ?? 'Assigned to' }}</span><strong>{{ $bar['task']->assignee?->name ?? 'Unassigned' }}</strong><small>{{ $bar['assignmentCaption'] ?? 'Staff or crew' }}</small></button>
            <button type="button" class="tracker-bar-box" @disabled(in_array('follow_up', $bar['lockedPanels'] ?? [])) data-tracker-dialog="tracker-follow-up"><span>Follow up</span><strong>{{ $bar['followUpStatuses'][$bar['task']->follow_up_status ?? 'none'] }}</strong><small class="tracker-follow-up-caption">{{ $bar['task']->follow_up_date?->format('j M Y') ?? 'No follow-up date' }} · {{ $bar['task']->notes->count() }} notes</small></button>
        </div>
        @if($bar['status']['detail'] ?? null)<p class="tracker-current-progress" role="status"><strong>{{ in_array($bar['status']['key'], ['complete', 'not_required'], true) ? 'Progress:' : 'Next steps:' }}</strong> {{ $bar['status']['detail'] }}</p>@endif
    </details>
    <div class="tracker-bar-footer">
        <details class="tracker-task-guide">
            <summary>Task instructions</summary>
            <p>{{ $bar['definition']['description'] }}</p>
            <ol>@foreach($bar['definition']['instructions'] ?? [] as $instruction)<li>{{ $instruction }}</li>@endforeach</ol>
        </details>
        @if($bar['issuesUrl'] ?? null)<p class="tracker-workspace-links"><a href="{{ $bar['issuesUrl'] }}">Issues &amp; follow-ups @if($bar['issueCount'] ?? 0)<span class="badge pending">{{ $bar['issueCount'] }}</span>@endif →</a></p>@endif
    </div>
    <p data-tracker-message role="status" style="margin:8px 0 0" hidden></p>
</section>
@foreach(['status' => 'Status', 'due' => 'Due date', 'assignment' => 'Assigned to', 'follow_up' => 'Follow up'] as $panel => $panelLabel)
@continue(in_array($panel, $bar['lockedPanels'] ?? []) || ($panel === 'due' && $taskComplete))
<dialog class="tracker-bar-dialog" id="tracker-{{ str_replace('_', '-', $panel) }}" aria-labelledby="tracker-{{ $panel }}-title" @if($errors->any() && old('panel') === $panel) data-tracker-reopen @endif>
    <header><h2 id="tracker-{{ $panel }}-title">{{ $panelLabel }}</h2><button type="button" class="secondary" data-tracker-close aria-label="Close {{ strtolower($panelLabel) }}">×</button></header>
    @if($errors->any() && old('panel') === $panel)<p role="alert" style="color:#b42331">{{ $errors->first() }}</p>@endif
    <form method="POST" action="{{ $bar['updateUrl'] }}">@csrf @method('PATCH')<input type="hidden" name="panel" value="{{ $panel }}">
        @if($panel === 'status')
            @if($bar['automaticOnly'] ?? false)
                <p class="muted">{{ $bar['automaticHelp'] ?? 'This status updates from the fields below. Confirm the final family count and fill the required seats for every concert to complete it. DR portraits remain Not required.' }}</p>
            @elseif($bar['manualTask'] ?? false)
                <p>{{ $bar['manualHelp'] ?? 'Record files received outside the portal, or mark this task not required when no studio media is needed. Uploaded files must be approved individually.' }}</p>
                <label>Tracker status<select name="status_override">@foreach($bar['statuses'] as $value => $label)<option value="{{ $value }}" @selected($bar['task']->status === $value)>{{ $label }}</option>@endforeach</select></label>
            @elseif($bar['emailTask'] ?? false)
                <p class="muted">Sending this email completes the task automatically. Choose Approved if the email does not need to be sent. Manual approval does not send an email or change the booking approval.</p>
                <label>Tracker status<select name="status_override"><option value="approved" @selected($bar['task']->status_override === 'complete')>Approved — email not needed</option>@foreach($bar['statuses'] as $value => $label)<option value="{{ $value }}" @selected($bar['task']->status === $value)>{{ $label }}</option>@endforeach</select></label>
            @else
                <p class="muted">Update the booking status. Received opens an optional acknowledgement; approval and cancellation open a notification to review before sending.</p>
                @if(isset($contactReview) && $contactReview['studio'])<input type="hidden" name="studio_uuid" value="{{ $contactReview['studio']->uuid }}">@endif
                <label>Booking status<select name="status_override" data-booking-status>@foreach($bar['statuses'] as $value => $label)<option value="{{ $value }}" @selected(old('status_override', $bar['bookingStatus']) === $value)>{{ $label }}</option>@endforeach</select></label>
                <div data-booking-partial @if(old('status_override', $bar['bookingStatus']) !== 'partial_approval') hidden @endif>
                    <p>Select the events to approve. Unselected events remain pending.</p>
                    @foreach($bar['bookingItems'] as $bookingItem)
                        @if($bookingItem->approval_status === 'pending')<label class="choice"><input type="checkbox" name="event_ids[]" value="{{ $bookingItem->uuid }}" @checked(in_array($bookingItem->uuid, old('event_ids', [])))><span>{{ $bookingItem->title ?: 'Event' }} · {{ $bookingItem->event_date->format('j M Y') }}</span></label>
                        @else<p>{{ $bookingItem->title ?: 'Event' }} · {{ ucfirst($bookingItem->approval_status) }}</p>@endif
                    @endforeach
                </div>
                <label data-booking-cancellation @if(old('status_override', $bar['bookingStatus']) !== 'cancelled') hidden @endif>Reason for cancellation<textarea name="reason" maxlength="3000">{{ old('reason') }}</textarea><small>The reason is recorded and included in the editable studio email.</small></label>
            @endif
        @elseif($panel === 'due')
            <label>Due date<input type="date" name="due_date_override" value="{{ old('due_date_override', $bar['dueDate']?->format('Y-m-d')) }}"></label><p class="muted">Clear the field to restore the standard task deadline, or no deadline where none is defined.</p>
        @elseif($panel === 'assignment')
            <label>{{ $bar['assignmentLabel'] ?? 'Responsible staff or crew member' }}<select name="assignee_user_id"><option value="">Unassigned</option>@foreach($bar['assignees'] as $person)<option value="{{ $person->id }}" @selected((string) old('assignee_user_id', $bar['task']->assignee_user_id) === (string) $person->id)>{{ $person->name }}</option>@endforeach</select></label><p class="muted">This assigns responsibility for the task. Event crew rosters are managed separately.</p>
        @else
            <label>Follow-up status<select name="follow_up_status">@foreach($bar['followUpStatuses'] as $value => $label)<option value="{{ $value }}" @selected(old('follow_up_status', $bar['task']->follow_up_status ?? 'none') === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>Follow-up date<input type="date" name="follow_up_date" value="{{ old('follow_up_date', $bar['task']->follow_up_date?->format('Y-m-d')) }}"></label>
            <label>Add a note<textarea name="note" rows="3" maxlength="3000">{{ old('panel') === 'follow_up' ? old('note') : '' }}</textarea></label>
        @endif
        <footer><button type="button" class="secondary" data-tracker-close>Cancel</button>@unless($panel === 'status' && ($bar['automaticOnly'] ?? false))<button type="submit">Save {{ strtolower($panelLabel) }}</button>@endunless</footer>
    </form>
    @if($panel === 'follow_up')
        <div class="tracker-bar-notes"><h3>Previous notes</h3>@forelse($bar['task']->notes as $note)<article class="tracker-bar-note"><strong>{{ $note->user?->name ?? 'Former staff member' }}</strong> <small class="muted">{{ $note->created_at->format('j M Y g:i a') }}</small><p>{{ $note->body }}</p>@if($note->follow_up_date)<small>Follow up {{ $note->follow_up_date->format('j M Y') }}</small>@endif</article>@empty<p class="muted">No notes yet.</p>@endforelse</div>
    @endif
</dialog>
@endforeach
@once
@push('scripts')
<script>
(() => {
    const alignTaskTabs = () => {
        const tabs = document.querySelector('.tracker-task-tabs');
        const current = tabs?.querySelector('[aria-current="page"]');
        if (!current) return;
        const bounds = tabs.getBoundingClientRect();
        const selected = current.getBoundingClientRect();
        if (selected.right > bounds.right || selected.left < bounds.left) {
            tabs.scrollLeft += selected.left - bounds.left;
        }
    };
    alignTaskTabs();
    const preserveExpandedControls = (bar, content) => {
        for (const selector of ['.tracker-task-controls', '.tracker-task-guide']) {
            const replacement = content.querySelector(selector);
            if (replacement) replacement.open = Boolean(bar.querySelector(selector)?.open);
        }
    };
    let refreshingStatus = false;
    const refreshStatus = async (options = {}) => {
        const bar = document.querySelector('.tracker-bar[data-status-url]');
        if (!bar || refreshingStatus || document.hidden || document.querySelector('.tracker-bar-dialog[open]')) return;
        refreshingStatus = true;
        try {
            const response = await fetch(bar.dataset.statusUrl, {headers:{Accept:'application/json'}});
            const result = await response.json();
            if (!response.ok || !result.success) throw Error(result.message || 'Could not refresh status.');
            const content = document.createElement('template');
            content.innerHTML = result.data.html;
            preserveExpandedControls(bar, content.content);
            if ([...document.querySelectorAll('.tracker-bar-dialog')].some(dialog => dialog.dataset.trackerDirty)) {
                bar.replaceWith(content.content.querySelector('.tracker-bar'));
            } else {
                document.querySelectorAll('.tracker-bar-dialog').forEach(dialog => dialog.remove());
                bar.replaceWith(content.content);
            }
            alignTaskTabs();
            if (options.manual) {
                const message = document.querySelector('[data-tracker-message]');
                message.hidden = false; message.textContent = result.message || 'Status refreshed.';
            }
        } catch (error) {
            const message = bar.querySelector('[data-tracker-message]');
            if (message) {message.hidden = false; message.textContent = 'Status could not refresh. Your saved changes are retained. Use Refresh status to retry.';}
        } finally {refreshingStatus = false;}
    };
    document.addEventListener('input', event => {
        const dialog = event.target.closest('.tracker-bar-dialog');
        if (dialog) dialog.dataset.trackerDirty = 'true';
    });
    document.addEventListener('change', event => {
        const dialog = event.target.closest('.tracker-bar-dialog');
        if (dialog) dialog.dataset.trackerDirty = 'true';
    });
    document.addEventListener('tracker-source-updated', refreshStatus);
    document.addEventListener('click', event => {if (event.target.closest('[data-tracker-refresh]')) refreshStatus({manual:true});});
    window.addEventListener('focus', refreshStatus);
    document.addEventListener('click', event => {
        const open = event.target.closest('[data-tracker-dialog]');
        const close = event.target.closest('[data-tracker-close]');
        if (open) document.getElementById(open.dataset.trackerDialog).showModal();
        if (close) close.closest('dialog').close();
    });
    document.addEventListener('change', event => {
        if (!event.target.matches('[data-booking-status]')) return;
        const form = event.target.form;
        form.querySelector('[data-booking-partial]').hidden = event.target.value !== 'partial_approval';
        form.querySelector('[data-booking-cancellation]').hidden = event.target.value !== 'cancelled';
    });
    document.addEventListener('submit', async event => {
        const form = event.target;
        const dialog = form.closest('.tracker-bar-dialog');
        if (!dialog || !window.fetch) return;
        event.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        if (!submit || submit.disabled) return;
        submit.disabled = true;
        let error = dialog.querySelector('[role="alert"]');
        if (!error) {
            error = document.createElement('p');
            error.setAttribute('role', 'alert');
            error.style.color = '#b42331';
            dialog.querySelector('header').after(error);
        }
        error.textContent = '';
        if (form.querySelector('[data-booking-status]') && window.bookingHasUnsavedChanges?.()) {
            error.textContent = 'Save the booking changes before changing its status.';
            submit.disabled = false;
            return;
        }
        try {
            const values = new FormData(form);
            if (['approved', 'partial_approval'].includes(values.get('status_override'))) {
                const studio = document.querySelector('[data-approve-booking] [name="studio_uuid"]');
                if (studio) values.set('studio_uuid', studio.value);
            }
            const response = await fetch(form.action, {method: 'POST', body: values, headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
            const result = await response.json();
            if (!response.ok) {
                error.textContent = Object.values(result.errors || {}).flat().join(' ') || result.message || 'Unable to save. Please try again.';
                return;
            }
            if (result.data.redirect) { window.location.assign(result.data.redirect); return; }
            const template = document.createElement('template');
            template.innerHTML = result.data.html;
            if (!template.content.querySelector('.tracker-bar')) throw new Error('Invalid response');
            preserveExpandedControls(document.querySelector('.tracker-bar'), template.content);
            const id = dialog.id;
            dialog.close();
            document.querySelectorAll('.tracker-bar-dialog').forEach(item => item.remove());
            document.querySelector('.tracker-bar').replaceWith(template.content);
            const message = document.querySelector('[data-tracker-message]');
            message.textContent = result.message;
            message.hidden = false;
            alignTaskTabs();
            document.querySelector(`[data-tracker-dialog="${id}"]`)?.focus({preventScroll:true});
        } catch (failure) {
            error.textContent = 'Unable to confirm the save. Your entries are still here. Check your connection and try again.';
        } finally {
            submit.disabled = false;
        }
    });
    document.querySelectorAll('[data-tracker-reopen]').forEach(dialog => dialog.showModal());
})();
</script>
@endpush
@endonce
