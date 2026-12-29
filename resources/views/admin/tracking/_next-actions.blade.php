@if($row['nextActions'] ?? [])
<details class="tracker-next-actions" style="margin-top:10px;text-align:left;font-size:12px;line-height:1.45">
    <summary style="cursor:pointer;font-weight:700">Next: <a href="{{ $row['nextActions'][0]['url'] }}">{{ $row['nextActions'][0]['label'] }}</a></summary>
    @foreach($row['nextActions'] as $action)
        <p style="margin:8px 0"><a href="{{ $action['url'] }}">{{ $action['label'] }} →</a><small>{{ $action['detail'] }}</small></p>
    @endforeach
</details>
@endif
