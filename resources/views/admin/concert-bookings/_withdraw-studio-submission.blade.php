@if(! $file->is_current && in_array($file->status, ['processing_error', 'scan_blocked', 'rejected', 'upload_expired', 'replacement_conflict'], true))
    <form method="post" action="{{ route('admin.concert-tracker.studio-event-files.review', $file) }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="status" value="withdrawn">
        <label>Reason for withdrawing this submission<textarea name="review_note" maxlength="2000" required></textarea></label>
        <button class="secondary" type="submit">Withdraw failed submission</button>
        <small class="muted">Removes the submission from the active workflow. Its private original and review record are retained.</small>
    </form>
@endif
