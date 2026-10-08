{{-- M08 S06 القبول والتسجيل (ص 50). لقطة حالات لا أحداث متراكمة؛ المدد وسيط بين حدثين مسجلين. --}}
@use('App\Services\Reports\ReportInsightService', 'RI')
@php
$fmt = fn ($n) => \Illuminate\Support\Number::format($n);
$e = $data['to_enrollment'];
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="sf-card overflow-hidden">
            <div class="m08-info"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="flex-1">{{ __('m08.admissions.note') }}</span></div>
            @if ($hasData)
                <div class="p-5 grid grid-cols-2 sm:grid-cols-5 gap-3">
                    @foreach ($data['counts'] as $key => $n)
                        <div class="m08-met">
                            <span class="text-xs text-muted">{{ __('m08.admissions.states.'.$key) }}</span>
                            <span class="font-display text-[26px] font-semibold">{{ $fmt($n) }}</span>
                        </div>
                    @endforeach
                </div>
            @else
                @include('reports.partials.zero')
            @endif
        </section>

        <section class="sf-card overflow-hidden">
            <div class="px-5 pt-4 pb-2">
                <h2 class="font-display text-base font-semibold">{{ __('m08.admissions.steps') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('m08.admissions.steps_hint') }}</p>
            </div>
            <div class="px-5 pb-4">
                @foreach ($data['steps'] as $key => $s)
                    <div class="flex flex-wrap items-center gap-3 py-[7px]">
                        <span class="w-[190px] text-[13px]">{{ __('m08.admissions.step.'.$key) }}</span>
                        <div class="m08-track" role="presentation"><div class="m08-fill" style="width: {{ $s['width'] }}%"></div></div>
                        <span class="font-display w-[50px] text-left font-semibold">{{ $s['days'] ?? '—' }}</span>
                        <span class="text-xs text-muted w-[150px]">{{ $s['median'] === null ? __('m08.funnel.no_pairs') : __('m08.admissions.median', ['d' => RI::formatDays($s['median'])]) }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        @include('reports.partials.aside-card', [
            'title' => __('m08.admissions.to_enrollment'),
            'rows' => [
                [__('m08.admissions.accepted'), $fmt($e['accepted'])],
                [__('m08.admissions.registered'), $fmt($e['registered'])],
                [__('m08.admissions.pending'), $fmt($e['pending'])],
                [__('m08.admissions.lost'), $fmt($e['lost'])],
            ],
            'note' => __('m08.admissions.to_enrollment_note'),
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.admissions.incomplete'),
            'rows' => [
                [__('m08.admissions.missing_doc'), $fmt($data['incomplete']['missing_docs']), $can('M04') ? route('applications.index', ['status' => 'needs_completion']) : null],
                [__('m08.admissions.no_reply'), __('m08.admissions.not_recorded'), null, 'text-xs'],
                [__('m08.admissions.unpaid'), __('m08.admissions.not_recorded'), null, 'text-xs'],
            ],
            'button' => $can('M04') ? [__('m08.admissions.open_queue'), route('applications.index', ['status' => 'accepted'])] : null,
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.admissions.basis'),
            'note' => __('m08.admissions.basis_note'),
        ])
    </aside>
</div>
