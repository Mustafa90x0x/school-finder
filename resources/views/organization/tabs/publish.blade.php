{{--
    M06 · المعاينة والنشر (التصميم): مرشحات المعاينة (اللغة · الفرع · العرض)، بطاقة «المعاينة» بصفحة ولي الأمر
    وشريط المسودة (معالجة النواقص · إرسال للمراجعة)، وعمود جانبي: التغييرات في هذه النسخة · النواقص الإلزامية · الأثر على الصفحة العامة.
--}}
@php
    $p = $preview;
    $L = $p['lang'];
    $t = fn (string $key, array $r = []) => __('messages.org.ui.' . $key, $r, $L);
    $missing = $readiness->where('done', false)->values();
    $previewQuery = fn (string $key, $value) => route('organization.index', array_filter(array_merge(
        ['tab' => 'publish', 'lang' => $p['lang'], 'branch' => $p['branch']?->id, 'device' => $p['device']],
        [$key => $value]
    )));
    $branchCount = $p['branches']->count();
    $branchesLabel = $branchCount === 1 ? $t('branches_1') : ($branchCount === 2 ? $t('branches_2') : $t('branches_n', ['count' => $branchCount]));
    $subtitle = collect([$p['city'], $branchCount ? $branchesLabel : null, $p['stagesLabel']])->filter()->implode(' · ');
    $missingText = match ($missing->count()) {
        0 => $ui('footer_ready'),
        1 => $ui('footer_missing_1'),
        2 => $ui('footer_missing_2'),
        default => $ui('footer_missing_n', ['count' => $missing->count()]),
    };
    $firstMissing = $missing->first();
@endphp

{{-- مرشحات المعاينة --}}
<div class="flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ $ui('preview_card') }}">
        @include('leads._filter_pill', ['key' => 'lang', 'label' => $ui('f_lang'), 'options' => $ui('langs'), 'current' => $p['lang'], 'url' => $previewQuery, 'neutral' => true])
        @include('leads._filter_pill', ['key' => 'branch', 'label' => $ui('f_branch'), 'options' => $p['branches']->pluck('name', 'id')->all(), 'current' => $p['branch']?->id, 'url' => $previewQuery, 'neutral' => true])
        @include('leads._filter_pill', ['key' => 'device', 'label' => $ui('f_device'), 'options' => $ui('devices'), 'current' => $p['device'], 'url' => $previewQuery, 'neutral' => true])
    </div>
    <p class="text-sm text-muted">{{ $ui('preview_note') }}</p>
</div>

<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_360px] gap-5 items-start">
    {{-- المعاينة --}}
    <section class="m06-card overflow-hidden min-w-0" aria-labelledby="sf-preview-title">
        <h2 id="sf-preview-title" class="px-5 pt-[18px] pb-3 m06-title">{{ $ui('preview_card') }}</h2>

        <div class="px-5 pb-5">
            <div class="mx-auto overflow-hidden rounded-xl border border-line bg-surface"
                 lang="{{ $L }}" dir="{{ $L === 'en' ? 'ltr' : 'rtl' }}">
                <div class="relative flex {{ $p['device'] === 'desktop' ? 'h-72' : 'h-48' }} items-center justify-center bg-gray-100 text-sm text-muted" x-data="{ broken: false }">
                    @if ($p['cover'])
                        <img x-show="!broken" src="{{ $p['cover']->url }}" alt="" class="absolute inset-0 h-full w-full object-cover" x-on:error="broken = true">
                    @endif
                    <span>{{ $t('cover') }}</span>
                </div>
                <div class="px-6 py-5 {{ $p['device'] === 'phone' ? '' : 'md:px-8' }}">
                    <div class="flex items-start gap-3">
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-xs text-muted" x-data="{ broken: false }">
                            @if ($p['logo'])
                                <img x-show="!broken" src="{{ $p['logo']->url }}" alt="{{ $t('logo') }}" class="h-full w-full rounded-lg object-cover" x-on:error="broken = true">
                                <span x-cloak x-show="broken">{{ $t('logo') }}</span>
                            @else
                                {{ $t('logo') }}
                            @endif
                        </span>
                        <div class="min-w-0">
                            <h3 class="text-2xl font-bold font-display">{{ $org->name }}</h3>
                            @if ($subtitle)<p class="mt-0.5 text-sm text-muted">{{ $subtitle }}</p>@endif
                        </div>
                    </div>
                    @if ($org->description)
                        <p class="mt-4 leading-relaxed">{{ $org->description }}</p>
                    @endif
                    @if ($L === 'en')
                        <p class="mt-2 text-xs text-amber-700" lang="ar" dir="rtl">{{ $ui('en_content_note') }}</p>
                    @endif

                    <div class="mt-4 flex flex-wrap gap-2 text-sm">
                        <span class="m06-bd b-gray">{{ $t('chip_seats', ['value' => $p['seats'] !== null ? Number::format($p['seats']) : $t('from_m05')]) }}</span>
                        <span class="m06-bd b-gray">{{ $t('chip_fees', ['value' => $p['fees'] ? $t('fees_value', ['count' => $p['fees']]) : $t('from_m05')]) }}</span>
                        <span class="m06-bd b-gray">{{ $t('chip_visit', ['value' => $p['nextVisit'] ? $t('visit_value', ['date' => $p['nextVisit']->locale($L)->translatedFormat('l j F')]) : $t('from_m03')]) }}</span>
                    </div>

                    {{-- أزرار ولي الأمر — معاينة فقط --}}
                    <div class="mt-5 flex flex-wrap gap-2" aria-hidden="true">
                        <span class="sf-btn sf-btn-primary pointer-events-none">{{ $t('cta_apply') }}</span>
                        <span class="sf-btn sf-btn-secondary pointer-events-none">{{ $t('cta_visit') }}</span>
                        <span class="sf-btn sf-btn-secondary pointer-events-none">{{ $t('cta_inquiry') }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- شريط الحالة (لوحة التصميم ص 34): مسودة · جاهزة · قيد المراجعة · منشورة · تحتاج تعديلًا · غير منشورة --}}
        @php
            $pp = fn (string $key, array $r = []) => __('m06.publish.' . $key, $r);
            $returnBag = $errors->getBag('m06_return');
            $returnedBy = $publicProfile->returnedBy?->name;
            $editorTab = $changes->first()['area'] ?? ($firstMissing['tab'] ?? 'basic');
            $noWrite = __('m06.no_write');
        @endphp
        <div class="border-t border-line bg-[#FAF8F4] px-5 py-4" x-data="{ returning: @js($returnBag->any()), notes: false }">
            @if ($errors->has('publish_form') || $errors->getBag('m06')->has('publish'))
                <div class="mb-3 rounded-xl bg-red-100 border border-red-500/30 px-3 py-2 text-sm text-red-700" role="alert">{{ $errors->first('publish_form') ?: $errors->getBag('m06')->first('publish') }}</div>
            @endif
            <div class="flex flex-wrap items-center gap-3">
                @switch($pubState)
                    @case('draft')
                        <span id="op-miss" class="grow text-sm">{{ $changes->isNotEmpty() ? $pp('draft_line', ['changes' => trans_choice('m06.header.changes', $changes->count(), ['count' => $changes->count()]), 'missing' => $missingText]) : $ui('footer_first') . ' · ' . $missingText }}</span>
                        @if ($firstMissing)
                            <a href="{{ $tabUrl($firstMissing['tab']) }}" class="sf-btn sf-btn-secondary">{{ $ui('fix_missing') }}</a>
                        @endif
                        <button type="button" class="sf-btn sf-btn-primary" disabled aria-describedby="op-miss" title="{{ $missingText }}">{{ $ui('submit_review') }}</button>
                        @break
                    @case('ready')
                        <span class="grow text-sm">{{ $pp('ready_line') }}</span>
                        <a href="#sf-changes-title" class="sf-btn sf-btn-secondary">{{ $pp('show_changes') }}</a>
                        <form method="POST" action="{{ route('organization.submit-review') }}">
                            @csrf
                            <button type="submit" class="sf-btn sf-btn-primary" @disabled(! $canWrite) @if (! $canWrite) title="{{ $noWrite }}" @endif>{{ $ui('submit_review') }}</button>
                        </form>
                        @break
                    @case('review')
                        <span class="grow text-sm">{{ $pp('review_line', ['when' => \App\Services\OrgDraftService::when($org->review_requested_at)]) }}</span>
                        <form method="POST" action="{{ route('organization.withdraw-review') }}">
                            @csrf
                            <button type="submit" class="sf-btn sf-btn-secondary" @disabled(! $canWrite) @if (! $canWrite) title="{{ $noWrite }}" @endif>{{ $pp('withdraw') }}</button>
                        </form>
                        @if ($canApprove)
                            <button type="button" class="sf-btn sf-btn-secondary" @click="returning = true">{{ $pp('return') }}</button>
                            <form method="POST" action="{{ route('organization.publish') }}">
                                @csrf
                                <button type="submit" class="sf-btn sf-btn-primary" @disabled($missing->isNotEmpty()) @if ($missing->isNotEmpty()) title="{{ $missingText }}" @endif>{{ $ui('approve_publish') }}</button>
                            </form>
                        @endif
                        @break
                    @case('published')
                        <span class="grow text-sm">{{ $pp('published_line', ['rev' => $org->published_rev, 'when' => \App\Services\OrgDraftService::when($lastPublished?->created_at ?? $org->published_at), 'by' => $lastPublished?->author?->name ?? __('m06.overview.publish_owner_value')]) }}</span>
                        <a href="{{ $tabUrl('publishlog') }}" class="sf-btn sf-btn-secondary">{{ $pp('versions') }}</a>
                        @if ($canApprove)
                            <form method="POST" action="{{ route('organization.unpublish') }}">
                                @csrf
                                <button type="submit" class="sf-btn sf-btn-secondary">{{ $pp('unpublish') }}</button>
                            </form>
                        @else
                            <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ $pp('approver_only') }}">{{ $pp('unpublish') }}</button>
                        @endif
                        @break
                    @case('needs_fix')
                        <span class="grow text-sm">{{ $pp('needs_fix_line', ['reason' => $publicProfile->review_return_reason]) }}</span>
                        <button type="button" class="sf-btn sf-btn-secondary" @click="notes = !notes" :aria-expanded="notes">{{ $pp('show_notes') }}</button>
                        <a href="{{ $tabUrl($editorTab) }}" class="sf-btn sf-btn-primary">{{ $pp('open_editor') }}</a>
                        @break
                    @case('unpublished')
                        <span class="grow text-sm">{{ $pp('unpublished_line') }}</span>
                        @if ($canApprove)
                            <form method="POST" action="{{ route('organization.publish') }}">
                                @csrf
                                <button type="submit" class="sf-btn sf-btn-primary" @disabled($missing->isNotEmpty()) @if ($missing->isNotEmpty()) title="{{ $missingText }}" @endif>{{ $pp('publish_now') }}</button>
                            </form>
                        @else
                            <button type="button" class="sf-btn sf-btn-primary" disabled title="{{ $pp('approver_only') }}">{{ $pp('publish_now') }}</button>
                        @endif
                        @break
                @endswitch
            </div>

            @if ($pubState === 'needs_fix')
                <div x-cloak x-show="notes" class="mt-3 rounded-lg border border-line bg-surface px-4 py-3 text-sm">
                    <div class="font-semibold">{{ $pp('notes_title') }}</div>
                    <p class="mt-1">{{ $publicProfile->review_return_reason }}</p>
                    <p class="mt-1 text-xs text-muted">{{ $pp('returned_by', ['by' => $returnedBy ?? $ui('unknown_author'), 'when' => \App\Services\OrgDraftService::when($publicProfile->review_returned_at)]) }}</p>
                </div>
            @endif

            @if ($pubState === 'review' && $canApprove)
                <div x-cloak x-show="returning" class="sf-modal-backdrop" @keydown.escape.window="returning = false">
                    <div class="sf-modal-panel" @click.outside="returning = false" role="dialog" aria-modal="true" aria-labelledby="m06-ret">
                        <form method="POST" action="{{ route('organization.return-review') }}" class="p-5 m06-fld space-y-3.5">
                            @csrf
                            <h2 id="m06-ret" class="m06-title">{{ $pp('return_title') }}</h2>
                            <div>
                                <label for="ret-reason">{{ $pp('return_reason') }}</label>
                                <textarea id="ret-reason" name="reason" rows="3" required>{{ old('reason') }}</textarea>
                                @if ($returnBag->any())<p class="mt-1 text-xs text-red-700">{{ $returnBag->first() }}</p>@endif
                            </div>
                            <div class="flex justify-end gap-2">
                                <button type="button" class="sf-btn sf-btn-ghost" @click="returning = false">{{ __('m06.cancel') }}</button>
                                <button type="submit" class="sf-btn sf-btn-primary">{{ $pp('return') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </section>

    {{-- العمود الجانبي --}}
    <aside class="space-y-5">
        <section class="m06-card px-5 py-[18px]" aria-labelledby="sf-changes-title">
            <h2 id="sf-changes-title" class="m06-title">{{ $ui('changes_title') }}</h2>
            @if ($changes->isEmpty())
                <p class="mt-3 text-sm text-muted">{{ $ui('no_changes') }}</p>
            @else
                <ul class="mt-2 divide-y divide-line">
                    @foreach ($changes->take(6) as $change)
                        <li class="flex items-center justify-between gap-3 py-2.5 text-[13px]">
                            <div class="min-w-0">
                                <a href="{{ $tabUrl($change['area']) }}" class="font-semibold text-primary-700 hover:underline">{{ $change['label'] }}</a>
                                <div class="mt-0.5 text-sm text-muted">{{ \App\Services\OrgDraftService::when($change['at']) }} · {{ $change['by'] ?? $ui('unknown_author') }}</div>
                            </div>
                            <span class="m06-bd {{ $pubState === 'review' ? 'b-blue' : 'b-amber' }} shrink-0">{{ $pubState === 'review' ? $ui('badge_in_review') : $ui('badge_unpublished') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="m06-card px-5 py-[18px]" aria-labelledby="sf-missing-title">
            <h2 id="sf-missing-title" class="m06-title">{{ $ui('missing_title') }}</h2>
            @if ($missing->isEmpty())
                <p class="mt-3 text-sm text-muted">{{ $ui('no_missing') }}</p>
            @else
                <ul class="mt-2 divide-y divide-line">
                    @foreach ($missing as $item)
                        <li class="flex items-center justify-between gap-3 py-2.5 text-[13px]">
                            <a href="{{ $tabUrl($item['tab']) }}" class="font-semibold text-ink hover:text-primary-700">{{ $item['label'] }}</a>
                            <span class="sf-badge badge-amber shrink-0">{{ $ui('required_badge') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="mt-2 border-t border-line pt-3 text-sm text-muted">{{ $ui('missing_note') }}</p>
        </section>

        <section class="m06-card px-5 py-[18px]" aria-labelledby="sf-impact-title">
            <h2 id="sf-impact-title" class="m06-title">{{ $ui('impact_title') }}</h2>
            <dl class="mt-2 divide-y divide-line">
                <div class="flex items-start justify-between gap-3 py-2.5 text-[13px]">
                    <dt class="text-sm text-muted shrink-0">{{ $ui('impact_changes') }}</dt>
                    <dd class="font-semibold text-end">{{ $changes->isEmpty() ? $ui('impact_none') : $changes->take(3)->pluck('label')->implode(' · ') }}</dd>
                </div>
                <div class="flex items-start justify-between gap-3 py-2.5 text-[13px]">
                    <dt class="text-sm text-muted shrink-0">{{ $ui('impact_static') }}</dt>
                    <dd class="font-semibold text-end">{{ $ui('impact_static_value') }}</dd>
                </div>
            </dl>
            <p class="mt-1 border-t border-line pt-3 text-sm text-muted">{{ $ui('impact_note') }}</p>
        </section>
    </aside>
</div>
