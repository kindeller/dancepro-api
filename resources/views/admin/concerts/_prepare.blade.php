<form method="post" action="{{ route('admin.concerts.prepare', $item) }}">
    @csrf
    <button class="secondary">Prepare from event</button>
</form>
