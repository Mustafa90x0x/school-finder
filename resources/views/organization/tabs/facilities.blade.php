{{-- M06 S05 المرافق والخدمات (لوحة التصميم ص 32): جدول العناصر بنطاق الإتاحة + النقل المدرسي | نطاق الإتاحة · الجولة الافتراضية --}}
@php
    $s = fn (string $key, array $r = []) => __('m06.services.' . $key, $r);
    $cols = 'grid-template-columns:minmax(0,1.2fr) 110px minmax(0,1fr) 140px 80px';
    $statusBadge = function ($f) use ($s) {
        return match ($f->status) {
            'active' => $f->status_note ? ['b-teal', $s('status.active_note', ['note' => $f->status_note])] : ['b-green', $s('status.active')],
            'maintenance' => ['b-amber', $s('status.maintenance')],
            default => ['b-gray', $s('status.unavailable')],
        };
    };
    $branchList = fn ($f) => collect((array) $f->branch_ids)->map(fn ($id) => $branchNames[(int) $id] ?? null)->filter()->implode(' · ') ?: '—';
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="m06-card overflow-hidden" x-data="{ open: @js($errors->has('facility_form')) }">
            <div class="m06-info"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="grow">{{ $s('notice') }}</span></div>
            @if ($facilityRows->isEmpty())
                <div class="m06-emp">
                    <x-icon name="grid" class="w-6 h-6 text-muted" />
                    <h3>{{ $s('empty_title') }}</h3>
                    <p>{{ $s('empty_body') }}</p>
                </div>
            @else
                <div role="table" aria-label="{{ __('messages.org.tabs.facilities') }}" class="overflow-x-auto">
                    <div class="min-w-[680px]">
                        <div role="row" class="m06-gh" style="{{ $cols }}">
                            <div role="columnheader">{{ $s('col_item') }}</div>
                            <div role="columnheader">{{ $s('col_kind') }}</div>
                            <div role="columnheader">{{ $s('col_branches') }}</div>
                            <div role="columnheader">{{ $s('col_status') }}</div>
                            <div role="columnheader"><span class="sr-only">{{ $s('update') }}</span></div>
                        </div>
                        @foreach ($facilityRows as $facility)
                            @php [$color, $label] = $statusBadge($facility); @endphp
                            <div role="row" class="m06-gr" style="{{ $cols }}" x-data="{ open: @js($errors->getBag('m06_facility_' . $facility->id)->any()) }">
                                <div role="cell" class="font-medium">{{ $facility->name }}</div>
                                <div role="cell">{{ $s('kinds.' . ($facility->kind ?? 'facility')) }}</div>
                                <div role="cell">{{ $branchList($facility) }}</div>
                                <div role="cell"><span class="m06-bd {{ $color }}">{{ $label }}</span></div>
                                <div role="cell">
                                    <button type="button" class="sf-btn sf-btn-secondary m06-btn-s" @click="open = true" @disabled(! $canWrite) @if (! $canWrite) title="{{ __('m06.no_write') }}" @endif aria-label="{{ $s('update') }}: {{ $facility->name }}">{{ $s('update') }}</button>
                                    @if ($canWrite)
                                        @include('organization.tabs._m06_facility_dialog', ['facility' => $facility])
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="px-5 py-3.5">
                <button type="button" class="sf-btn sf-btn-secondary" @click="open = true" @disabled(! $canWrite) @if (! $canWrite) title="{{ __('m06.no_write') }}" @endif><x-icon name="plus" class="w-4 h-4" />{{ $s('add') }}</button>
            </div>
            @if ($canWrite)
                @include('organization.tabs._m06_facility_dialog', ['facility' => null])
            @endif
        </section>

        @if ($transport)
            <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-transport">
                <h2 id="m06-transport" class="m06-title">{{ $s('transport_title') }}</h2>
                <div class="m06-row"><span class="k">{{ $s('transport_lines') }}</span><span class="v">{{ $transport->notes ? $transport->notes . ' · ' : '' }}{{ $s('transport_lines_value') }}</span></div>
                <div class="m06-row"><span class="k">{{ $s('transport_coverage') }}</span><span class="v">{{ $branchList($transport) }}</span></div>
                <div class="m06-row"><span class="k">{{ $s('transport_fees') }}</span><span class="v">
                    @if ($canModule['M05'])
                        <a href="{{ route('seats.index', ['tab' => 'fees']) }}" class="!text-primary-700 font-medium hover:underline">{{ $s('transport_fees_value') }}</a>
                    @else
                        <span class="text-muted" title="{{ __('m06.no_module', ['module' => __('messages.module.M05')]) }}">{{ $s('transport_fees_value') }}</span>
                    @endif
                </span></div>
                <p class="m06-note">{{ $s('transport_note') }}</p>
            </section>
        @endif
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-scope">
            <h2 id="m06-scope" class="m06-title">{{ $s('scope_title') }}</h2>
            <p class="m06-note">{{ $s('scope_note') }}</p>
        </section>
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-tour">
            <h2 id="m06-tour" class="m06-title">{{ $s('tour_title') }}</h2>
            <div class="m06-row"><span class="k">{{ $s('tour_status') }}</span><span class="v text-muted">{{ $s('tour_unavailable') }}</span></div>
            <div class="m06-row"><span class="k">{{ $s('tour_impact') }}</span><span class="v text-muted">{{ $s('tour_no_impact') }}</span></div>
            <p class="m06-note">{{ $s('tour_note') }}</p>
        </section>
    </aside>
</div>
