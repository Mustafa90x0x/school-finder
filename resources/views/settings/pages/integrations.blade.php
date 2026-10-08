{{-- S09 التكاملات (ص 72) — حالة صريحة لكل تكامل؛ لا «مربوط» دون تكامل فعلي. --}}
@php $color = ['connected' => 'green', 'configured' => 'teal', 'not_connected' => 'gray', 'inactive' => 'gray']; @endphp
<div class="m11-grid">
    <div class="space-y-4 min-w-0">
        <section class="sf-card overflow-hidden" aria-label="{{ __('settings_tabs.integrations') }}">
            <div class="flex items-center gap-2 px-5 py-3 bg-[#FAF8F4] border-b border-line text-xs">
                <x-icon name="info" class="w-4 h-4 shrink-0" />
                <span class="flex-1">{{ __('m11.integrations.intro') }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="m11-table">
                    <thead><tr>@foreach (__('m11.integrations.cols') as $i => $c)<th>@if ($i === 4)<span class="sr-only">{{ $c }}</span>@else{{ $c }}@endif</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach ($integrations as $it)
                        <tr data-integration="{{ $it['key'] }}">
                            <td class="min-w-[15rem]">
                                <div class="font-semibold {{ in_array($it['key'], ['whatsapp'], true) ? 'bidi-ltr' : '' }}">{{ __('m11.integrations.names.'.$it['key']) }}</div>
                                <div class="text-[11px] text-muted mt-0.5">{{ $it['reason'] }}</div>
                                @if ($it['note'])<div class="text-[11px] text-amber-700 mt-0.5">{{ $it['note'] }}</div>@endif
                            </td>
                            <td class="whitespace-nowrap"><x-badge :color="$color[$it['status']]">{{ __('m11.integrations.status.'.$it['status']) }}</x-badge>
                                @isset($it['tokens'])<div class="text-[11px] text-muted mt-1">{{ __('m11.integrations.tokens', ['n' => $it['tokens']]) }}</div>@endisset
                            </td>
                            <td class="text-xs whitespace-nowrap">{{ $it['last_sync'] ? \Illuminate\Support\Carbon::parse($it['last_sync'])->translatedFormat('j F · H:i') : '—' }}</td>
                            <td class="text-xs text-muted whitespace-nowrap">{{ $it['status'] === 'not_connected' || $it['status'] === 'inactive' ? __('m11.integrations.no_sync') : __('m11.integrations.no_errors') }}</td>
                            <td class="text-left whitespace-nowrap">
                                @if (isset($it['link']))
                                    <a class="sf-btn sf-btn-ghost sf-btn-sm" href="{{ route($it['link']['route']) }}">{{ $it['link']['label'] }}</a>
                                @endif
                                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ $canManage ? $it['reason'] : __('m11.no_manage_reason') }}">{{ __('m11.integrations.'.$it['action']) }}</button>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="m11-warn"><x-icon name="alert" class="w-4 h-4 shrink-0" />{{ __('m11.integrations.failure_note') }}</div>
        </section>
    </div>
    <aside class="space-y-4">
        @include('settings.pages._aside', ['title' => __('m11.integrations.scope_title'), 'kv' => collect(__('m11.integrations.scope'))->map(fn ($r) => [$r[0], e($r[1])])->all(), 'text' => __('m11.integrations.scope_note')])
        @include('settings.pages._aside', ['title' => __('m11.integrations.sis_title'), 'text' => __('m11.integrations.sis_text')])
        @include('settings.pages._aside', ['title' => __('m11.integrations.secrets_title'), 'text' => __('m11.integrations.secrets_text')])
    </aside>
</div>
