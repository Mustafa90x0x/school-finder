{{-- M06 S04 التعليم والبرامج (لوحة التصميم ص 31): جدول البرامج + سياسة القبول المعلنة | المراحل والصفوف · الترتيب --}}
@php
    $p = fn (string $key, array $r = []) => __('m06.programs.' . $key, $r);
    $cols = 'grid-template-columns:minmax(0,1.3fr) 96px 104px 196px minmax(0,1fr) 72px'; // حالة التقديم في سطر واحد (شارة «برنامج مستقبلي — لا يفتح تقديمًا»)
    $statusColor = config('m06.admission_statuses');
    $ordered = $programs->sortBy([['sort', 'asc'], ['id', 'asc']])->values();
    $policyBag = $errors->getBag('m06_policy');
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start" x-data="{ reorder: false }">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="m06-card overflow-hidden" x-data="{ open: @js($errors->has('program_form')) }">
            <div class="m06-info"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="grow">{{ $p('notice') }}</span></div>
            @if ($ordered->isEmpty())
                <div class="m06-emp">
                    <x-icon name="cap" class="w-6 h-6 text-muted" />
                    <h3>{{ $p('empty_title') }}</h3>
                    <p>{{ $p('empty_body') }}</p>
                </div>
            @else
                <div role="table" aria-label="{{ __('messages.org.tabs.programs') }}" class="overflow-x-auto">
                    <div class="min-w-[760px]">
                        <div role="row" class="m06-gh" style="{{ $cols }}">
                            <div role="columnheader">{{ $p('col_program') }}</div>
                            <div role="columnheader">{{ $p('col_curriculum') }}</div>
                            <div role="columnheader">{{ $p('col_languages') }}</div>
                            <div role="columnheader">{{ $p('col_status') }}</div>
                            <div role="columnheader">{{ $p('col_branches') }}</div>
                            <div role="columnheader"><span class="sr-only">{{ __('m06.edit') }}</span></div>
                        </div>
                        @foreach ($ordered as $program)
                            <div role="row" class="m06-gr" style="{{ $cols }}" x-data="{ open: @js($errors->getBag('m06_program_' . $program->id)->any()) }">
                                <div role="cell" class="font-medium min-w-0">
                                    {{ $program->name }}
                                    @unless ($program->is_active)<span class="m06-bd b-gray ms-1">{{ $p('hidden') }}</span>@endunless
                                </div>
                                <div role="cell">{{ $program->curriculum ?: '—' }}</div>
                                <div role="cell">{{ $program->languages ?: '—' }}</div>
                                <div role="cell"><span class="m06-bd b-{{ $statusColor[$program->admission_status] ?? 'gray' }}">{{ $p('statuses.' . $program->admission_status) }}</span></div>
                                <div role="cell">{{ collect((array) $program->branch_ids)->map(fn ($id) => $branchNames[(int) $id] ?? null)->filter()->implode(' · ') ?: '—' }}</div>
                                <div role="cell">
                                    <span x-show="!reorder">
                                        <button type="button" class="sf-btn sf-btn-secondary m06-btn-s" @click="open = true" @disabled(! $canWrite) @if (! $canWrite) title="{{ __('m06.no_write') }}" @endif aria-label="{{ __('m06.edit') }}: {{ $program->name }}">{{ __('m06.edit') }}</button>
                                    </span>
                                    <span x-cloak x-show="reorder" class="inline-flex gap-1">
                                        @foreach (['up' => 'arrow-right', 'down' => 'arrow-left'] as $dir => $icon)
                                            <form method="POST" action="{{ route('organization.programs.move', $program) }}">
                                                @csrf <input type="hidden" name="direction" value="{{ $dir }}">
                                                <button type="submit" class="sf-btn sf-btn-secondary m06-btn-s !px-2" aria-label="{{ __('m06.' . $dir) }}: {{ $program->name }}" @disabled(($dir === 'up' && $loop->parent->first) || ($dir === 'down' && $loop->parent->last))>{{ $dir === 'up' ? '↑' : '↓' }}</button>
                                            </form>
                                        @endforeach
                                    </span>
                                    @if ($canWrite)
                                        @include('organization.tabs._m06_program_dialog', ['program' => $program])
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="flex flex-wrap gap-2 px-5 py-3.5">
                <button type="button" class="sf-btn sf-btn-secondary" @click="open = true" @disabled(! $canWrite) @if (! $canWrite) title="{{ __('m06.no_write') }}" @endif><x-icon name="plus" class="w-4 h-4" />{{ $p('add') }}</button>
                <button type="button" class="sf-btn sf-btn-secondary" @click="reorder = !reorder" :aria-pressed="reorder" @disabled(! $canWrite || $ordered->count() < 2) @if (! $canWrite) title="{{ __('m06.no_write') }}" @endif>
                    <span x-text="reorder ? @js($p('reorder_done')) : @js($p('reorder'))">{{ $p('reorder') }}</span>
                </button>
                @if ($canModule['M04'])
                    <a href="{{ route('applications.index') }}" class="sf-btn sf-btn-secondary">{{ $p('link_actual') }}</a>
                @else
                    <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ __('m06.no_module', ['module' => __('messages.module.M04')]) }}">{{ $p('link_actual') }}</button>
                @endif
            </div>
            @if ($canWrite)
                @include('organization.tabs._m06_program_dialog', ['program' => null])
            @endif
        </section>

        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-policy">
            <h2 id="m06-policy" class="m06-title">{{ $p('policy_title') }}</h2>
            <form method="POST" action="{{ route('organization.admission-policy') }}">
                @csrf
                <textarea name="admission_policy" rows="4" aria-labelledby="m06-policy" placeholder="{{ $p('policy_placeholder') }}" @disabled(! $canWrite)
                          class="w-full mt-3 border border-[#D8D3C8] rounded-lg px-3 py-2.5 text-sm">{{ old('admission_policy', $publicProfile->admission_policy) }}</textarea>
                @if ($policyBag->any())<p class="mt-1 text-xs text-red-700">{{ $policyBag->first() }}</p>@endif
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="m06-note grow">{{ $p('policy_note') }}</p>
                    @if ($canWrite)<button type="submit" class="sf-btn sf-btn-secondary mt-2">{{ $p('policy_save') }}</button>@endif
                </div>
            </form>
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-pstats">
            <h2 id="m06-pstats" class="m06-title">{{ $p('stats_title') }}</h2>
            <div class="m06-row"><span class="k">{{ $p('stats_stages') }}</span><span class="v">{{ Number::format($programStats['stages']) }}</span></div>
            <div class="m06-row"><span class="k">{{ $p('stats_open') }}</span><span class="v">{{ Number::format($programStats['open_grades']) }}</span></div>
            <div class="m06-row"><span class="k">{{ $p('stats_described') }}</span><span class="v">{{ Number::format($programStats['described_grades']) }}</span></div>
            @if ($canModule['M05'])
                <a href="{{ route('seats.index') }}" class="sf-btn sf-btn-secondary w-full mt-3">{{ $p('seat_matrix') }}</a>
            @else
                <button type="button" class="sf-btn sf-btn-secondary w-full mt-3" disabled title="{{ __('m06.no_module', ['module' => __('messages.module.M05')]) }}">{{ $p('seat_matrix') }}</button>
            @endif
        </section>
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-porder">
            <h2 id="m06-porder" class="m06-title">{{ $p('order_title') }}</h2>
            <p class="m06-note">{{ $p('order_note') }}</p>
        </section>
    </aside>
</div>
