{{-- M06 S10 سجل النشر (لوحة التصميم ص 37): المسودة الحالية + الإصدارات المنشورة بالمعاينة والمقارنة والاستعادة | ما يُحفظ لكل إصدار · المقارنة --}}
@php
    $vv = fn (string $key, array $x = []) => __('m06.versions.' . $key, $x);
    $cols = 'grid-template-columns:90px minmax(0,1.3fr) 100px minmax(0,1fr) 100px 216px'; // عمود الإجراءات يتسع لـ «معاينة · مقارنة · استعادة» في سطر واحد
    $currentRev = (int) $org->published_rev;
    $noWrite = __('m06.no_write');
    $statusFor = function ($log) use ($currentRev, $org, $vv) {
        if ((int) $log->rev === $currentRev) {
            return $org->is_published ? ['b-gray', $vv('published')] : ['b-gray', $vv('withdrawn')];
        }

        return ['b-gray', $vv('published_before')];
    };
    $changeLabels = ['added' => $vv('change_added'), 'removed' => $vv('change_removed'), 'changed' => $vv('change_changed')];
@endphp

@if ($versionRows->isEmpty())
    <section class="m06-card">
        <div class="m06-emp">
            <x-icon name="database" class="w-6 h-6 text-muted" />
            <h3>{{ $vv('empty_title') }}</h3>
            <p>{{ $vv('empty_body') }}</p>
        </div>
    </section>
@else
<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        @if ($errors->getBag('m06')->has('version'))
            <div class="rounded-xl bg-red-100 border border-red-500/30 px-4 py-3 text-sm text-red-700" role="alert">{{ $errors->getBag('m06')->first('version') }}</div>
        @endif

        {{-- معاينة إصدار --}}
        @if ($viewVersion)
            @php $snap = (array) $viewVersion->snapshot; @endphp
            <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-vview">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="m06-vview" class="m06-title">{{ $vv('preview_heading', ['rev' => $viewVersion->rev]) }}</h2>
                    <a href="{{ $tabUrl('publishlog') }}" class="text-xs font-medium text-primary-700 hover:underline">{{ $vv('back') }}</a>
                </div>
                @if ($snap === [])
                    <p class="mt-3 text-sm text-muted">{{ $vv('no_snapshot') }}</p>
                @else
                    <div class="mt-3 rounded-xl border border-line p-4">
                        <div class="font-display text-xl font-semibold">{{ $snap['profile']['name'] ?? '—' }}</div>
                        <p class="mt-2 text-sm">{{ $snap['profile']['description'] ?? '' }}</p>
                        @if (! empty($snap['profile']['about']))<p class="mt-2 text-sm text-muted">{{ $snap['profile']['about'] }}</p>@endif
                        <div class="mt-3 grid sm:grid-cols-3 gap-3 text-[13px]">
                            <div><div class="font-semibold mb-1">{{ __('messages.org.tabs.programs') }}</div>@foreach (collect($snap['programs'] ?? [])->where('is_active', true) as $pr)<div>{{ $pr['name'] }}</div>@endforeach</div>
                            <div><div class="font-semibold mb-1">{{ __('messages.org.tabs.facilities') }}</div>@foreach (collect($snap['facilities'] ?? [])->where('status', '!=', 'unavailable') as $fa)<div>{{ $fa['name'] }}</div>@endforeach</div>
                            <div><div class="font-semibold mb-1">{{ __('messages.org.tabs.media') }}</div>@foreach ($snap['media'] ?? [] as $md)<div>{{ $md['title'] ?: $md['type'] }}</div>@endforeach</div>
                        </div>
                    </div>
                @endif
            </section>
        @endif

        {{-- مقارنة --}}
        @if ($compareVersion)
            <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-vcmp">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="m06-vcmp" class="m06-title">{{ $vv('compare_heading', ['rev' => $compareVersion->rev, 'with' => $compareWith ? $vv('with_version', ['rev' => $compareWith->rev]) : $vv('with_draft')]) }}</h2>
                    <div class="flex flex-wrap items-center gap-1.5 text-xs">
                        <span class="text-muted">{{ $vv('compare_with') }}:</span>
                        <a href="{{ $tabUrl('publishlog', ['compare' => $compareVersion->id]) }}" class="sf-chip !min-h-0 !py-0.5 {{ $compareWith ? '' : 'sf-chip-active' }}">{{ $vv('with_draft') }}</a>
                        @foreach ($versionRows->where('id', '!=', $compareVersion->id)->take(6) as $other)
                            <a href="{{ $tabUrl('publishlog', ['compare' => $compareVersion->id, 'with' => $other->id]) }}" class="sf-chip !min-h-0 !py-0.5 {{ $compareWith?->id === $other->id ? 'sf-chip-active' : '' }}">{{ $vv('with_version', ['rev' => $other->rev]) }}</a>
                        @endforeach
                        <a href="{{ $tabUrl('publishlog') }}" class="ms-2 font-medium text-primary-700 hover:underline">{{ $vv('back') }}</a>
                    </div>
                </div>
                @if (empty($compareVersion->snapshot))
                    <p class="mt-3 text-sm text-muted">{{ $vv('no_snapshot') }}</p>
                @elseif ($diff === [])
                    <p class="mt-3 text-sm text-muted">{{ $vv('no_diff') }}</p>
                @else
                    <div class="mt-3 overflow-x-auto">
                        <table class="sf-table w-full text-[13px]">
                            <thead><tr><th class="text-right">{{ __('m06.versions.col_changes') }}</th><th class="text-right"></th><th class="text-right">{{ $vv('from') }}</th><th class="text-right">{{ $vv('to') }}</th></tr></thead>
                            <tbody>
                                @foreach ($diff as $d)
                                    <tr>
                                        <td><span class="text-muted">{{ $vv('sections')[$d['section']] ?? $d['section'] }} ·</span> {{ $d['label'] }}</td>
                                        <td><span class="m06-bd {{ ['added' => 'b-green', 'removed' => 'b-red', 'changed' => 'b-amber'][$d['change']] }}">{{ $changeLabels[$d['change']] }}</span></td>
                                        <td class="text-muted">{{ $d['from'] ?? '' }}</td>
                                        <td>{{ $d['to'] ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif

        <section class="m06-card overflow-hidden">
            <div class="m06-info"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="grow">{{ $vv('notice') }}</span></div>
            <div role="table" aria-label="{{ __('messages.org.tabs.publishlog') }}" class="overflow-x-auto">
                <div class="min-w-[720px]">
                    <div role="row" class="m06-gh" style="{{ $cols }}">
                        <div role="columnheader">{{ $vv('col_version') }}</div>
                        <div role="columnheader">{{ $vv('col_changes') }}</div>
                        <div role="columnheader">{{ $vv('col_time') }}</div>
                        <div role="columnheader">{{ $vv('col_by') }}</div>
                        <div role="columnheader">{{ $vv('col_status') }}</div>
                        <div role="columnheader"><span class="sr-only">{{ __('m06.open') }}</span></div>
                    </div>
                    <div role="row" class="m06-gr" style="{{ $cols }}">
                        <div role="cell" class="font-medium">{{ $vv('current_draft') }}</div>
                        <div role="cell">{{ $changes->isNotEmpty() ? $changes->take(3)->pluck('label')->implode(' · ') : $vv('no_draft_changes') }}</div>
                        <div role="cell">{{ $lastChangeAt ? \App\Services\OrgDraftService::when($lastChangeAt) : '—' }}</div>
                        <div role="cell">{{ $changes->isNotEmpty() ? ($lastChangeBy ?? $ui('unknown_author')) : '—' }}</div>
                        <div role="cell">@if ($changes->isNotEmpty())<span class="m06-bd b-amber">{{ $vv('unpublished') }}</span>@else — @endif</div>
                        <div role="cell"><a href="{{ $tabUrl('publish') }}" class="sf-btn sf-btn-secondary m06-btn-s">{{ $vv('open_editor') }}</a></div>
                    </div>
                    @foreach ($versionRows as $log)
                        @php [$color, $label] = $statusFor($log); $hasSnap = ! empty($log->snapshot); @endphp
                        <div role="row" class="m06-gr" style="{{ $cols }}" x-data="{ confirming: false }">
                            <div role="cell" class="font-medium">{{ $vv('version', ['rev' => $log->rev]) }}</div>
                            <div role="cell">{{ $log->changes_summary ?: ($log->note ?: $vv('no_summary')) }}</div>
                            <div role="cell" class="text-muted">{{ $log->created_at?->translatedFormat('j F') }} <span dir="ltr">{{ $log->created_at?->format('H:i') }}</span></div>
                            <div role="cell">{{ $log->author?->name ?? $ui('unknown_author') }}</div>
                            <div role="cell"><span class="m06-bd {{ $color }}">{{ $label }}</span></div>
                            <div role="cell" class="flex flex-nowrap gap-1 whitespace-nowrap">
                                @if ($hasSnap)
                                    <a href="{{ $tabUrl('publishlog', ['view' => $log->id]) }}" class="sf-btn sf-btn-secondary m06-btn-xs">{{ $vv('preview') }}</a>
                                    <a href="{{ $tabUrl('publishlog', ['compare' => $log->id]) }}" class="sf-btn sf-btn-secondary m06-btn-xs">{{ $vv('compare') }}</a>
                                    <form method="POST" action="{{ route('organization.versions.restore', $log) }}">
                                        @csrf
                                        <button type="button" x-show="!confirming" class="sf-btn sf-btn-secondary m06-btn-xs" @click="confirming = true" @disabled(! $canWrite)
                                                title="{{ $canWrite ? $vv('restore_hint', ['rev' => $log->rev]) : $noWrite }}">{{ $vv('restore') }}</button>
                                        <button type="submit" x-cloak x-show="confirming" class="sf-btn sf-btn-primary m06-btn-xs" title="{{ $vv('restore_hint', ['rev' => $log->rev]) }}">{{ $vv('restore_confirm') }}</button>
                                    </form>
                                @else
                                    @foreach (['preview', 'compare', 'restore'] as $act)
                                        <button type="button" class="sf-btn sf-btn-secondary m06-btn-xs" disabled title="{{ $vv('no_snapshot') }}">{{ $vv($act) }}</button>
                                    @endforeach
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-kept">
            <h2 id="m06-kept" class="m06-title">{{ $vv('kept_title') }}</h2>
            <div class="m06-row"><span class="k">{{ $vv('kept_content') }}</span><span class="v">{{ $vv('kept_content_value') }}</span></div>
            <div class="m06-row"><span class="k">{{ $vv('kept_who') }}</span><span class="v">{{ $vv('kept_who_value') }}</span></div>
            <div class="m06-row"><span class="k">{{ $vv('kept_review') }}</span><span class="v">{{ $vv('kept_review_value') }}</span></div>
            <p class="m06-note">{{ $vv('kept_note') }}</p>
        </section>
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-cmpn">
            <h2 id="m06-cmpn" class="m06-title">{{ $vv('compare_title') }}</h2>
            <p class="m06-note">{{ $vv('compare_note') }}</p>
        </section>
    </aside>
</div>
@endif
