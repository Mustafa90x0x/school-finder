{{-- «آخر ما نُفِّذ في هذه الجلسة» — سطران فقط؛ والسجل الكامل في سجل التدقيق --}}
@if (! empty($sessionLog))
    <div class="sf-card px-5 py-3" role="status">
        <div class="text-sm font-semibold">{{ __('m03.session_log') }}</div>
        @foreach ($sessionLog as $line)
            <div class="mt-1 text-xs text-muted">{{ $line }}</div>
        @endforeach
    </div>
@endif
