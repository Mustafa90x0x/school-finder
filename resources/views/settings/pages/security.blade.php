{{-- S12 الوصول والأمان (ص 75) — يُعرض لصاحب m11.settings.manage فقط. --}}
<div class="m11-grid">
    <div class="space-y-4 min-w-0">
        @include('settings.pages._rowscard', ['cardTitle' => __('m11.rows.security.card')])

        <section class="sf-card p-5" aria-labelledby="m11-sessions">
            <div class="flex items-center justify-between gap-3">
                <h2 id="m11-sessions" class="font-display font-semibold text-base">{{ __('m11.security.sessions_title') }}</h2>
                @php $otherSessions = $sessions->reject(fn ($s) => $s->current)->count(); @endphp
                <form method="POST" action="{{ route('settings.security.sessions.terminate') }}">
                    @csrf
                    <button class="sf-btn sf-btn-secondary sf-btn-sm" @disabled(! $sessionsAvailable || $otherSessions === 0) @if (! $sessionsAvailable) title="{{ __('m11.security.sessions_unavailable') }}" @elseif ($otherSessions === 0) title="{{ __('m11.security.end_all_reason') }}" @endif>{{ __('m11.security.end_all') }}</button>
                </form>
            </div>
            <p class="text-xs text-muted mt-1">{{ __('m11.security.sessions_hint') }}</p>
            @if (! $sessionsAvailable)
                <p class="text-xs text-amber-700">{{ __('m11.security.sessions_unavailable') }}</p>
            @endif
            @foreach ($sessions as $s)
                <div class="m11-row" data-session="{{ $s->key }}">
                    <div>
                        <div class="font-medium text-sm"><span class="bidi-ltr">{{ $s->agent }}</span>@if ($s->ip_address) · <span class="bidi-ltr text-muted">{{ $s->ip_address }}</span>@endif</div>
                        <div class="text-xs text-muted">{{ __('m11.security.last_activity', ['when' => \Illuminate\Support\Carbon::createFromTimestamp($s->last_activity)->diffForHumans()]) }}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-badge :color="$s->current ? 'teal' : 'green'">{{ $s->current ? __('m11.security.this_device') : __('m11.security.active') }}</x-badge>
                        @unless ($s->current)
                            <form method="POST" action="{{ route('settings.security.sessions.terminate') }}">
                                @csrf
                                <input type="hidden" name="session" value="{{ $s->key }}">
                                <button class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m11.security.end') }}</button>
                            </form>
                        @endunless
                    </div>
                </div>
            @endforeach
        </section>
        @include('settings.pages._others')
    </div>
    <aside class="space-y-4">
        @include('settings.pages._aside', ['title' => __('m11.security.expiry_title'), 'text' => __('m11.security.expiry_text')])
        @include('settings.pages._aside', ['title' => __('m11.security.secrets_title'), 'text' => __('m11.security.secrets_text')])
        @include('settings.pages._aside', ['title' => __('m11.security.audit_title'), 'kv' => [
            [__('m11.security.audit_rows.0.0'), '<a href="'.e(route('team.index', ['tab' => 'audit'])).'">'.e(__('m11.security.audit_rows.0.1')).'</a>'],
            [__('m11.security.audit_rows.1.0'), e(__('m11.security.audit_rows.1.1'))],
        ]])
    </aside>
</div>
