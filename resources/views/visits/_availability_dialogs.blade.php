{{-- حوارات التوافر: تعديل الأسبوع · إضافة فترة مستثناة · منسق مواعيد. الخادم يفرض القواعد نفسها. --}}
@php $err = $errors->getBag('m03'); @endphp

@if ($availConfigured)
    <div x-data="{ open: @js($err->has('days.*') || collect($err->keys())->contains(fn ($k) => str_starts_with($k, 'days.'))) }" x-on:sf-open-week.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m03-week-title">
                <form method="POST" action="{{ route('visits.availability.week') }}" class="p-5">
                    @csrf @method('PUT')
                    <input type="hidden" name="branch_id" value="{{ $b->id }}">
                    <h2 id="m03-week-title" class="text-base font-bold font-display">{{ __('m03.availability.week_dialog', ['branch' => $b->name]) }}</h2>
                    <p class="mt-1 text-xs text-muted">{{ __('m03.availability.week_hint') }}</p>
                    <div class="mt-4 space-y-2">
                        <div class="grid grid-cols-[6rem_auto_1fr_1fr] gap-2 text-xs font-semibold text-muted" aria-hidden="true">
                            <span></span><span></span><span>{{ __('m03.availability.from') }}</span><span>{{ __('m03.availability.to') }}</span>
                        </div>
                        @foreach ($availDays as $d)
                            @php $w = $d['weekday']; $row = $d['row']; @endphp
                            <div class="grid grid-cols-[6rem_auto_1fr_1fr] items-center gap-2" x-data="{ on: @js((bool) old("days.$w.is_open", $row?->is_open)) }">
                                <span class="text-sm font-semibold">{{ __('m03.weekdays.' . $w) }}</span>
                                <label class="flex items-center gap-1 text-xs">
                                    <input type="hidden" name="days[{{ $w }}][is_open]" value="0">
                                    <input type="checkbox" name="days[{{ $w }}][is_open]" value="1" x-model="on"> {{ __('m03.availability.open_label') }}
                                </label>
                                <label class="sr-only" for="m03-w-{{ $w }}-from">{{ __('m03.weekdays.' . $w) }} — {{ __('m03.availability.from') }}</label>
                                <input id="m03-w-{{ $w }}-from" type="time" name="days[{{ $w }}][opens_at]" class="sf-input bidi-ltr" :disabled="! on" value="{{ old("days.$w.opens_at", $row?->opens_at) }}">
                                <label class="sr-only" for="m03-w-{{ $w }}-to">{{ __('m03.weekdays.' . $w) }} — {{ __('m03.availability.to') }}</label>
                                <input id="m03-w-{{ $w }}-to" type="time" name="days[{{ $w }}][closes_at]" class="sf-input bidi-ltr" :disabled="! on" value="{{ old("days.$w.closes_at", $row?->closes_at) }}">
                            </div>
                            @if ($err->has("days.$w"))
                                <p class="text-xs text-red-700" role="alert">{{ $err->first("days.$w") }}</p>
                            @endif
                        @endforeach
                    </div>
                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m03.availability.save_week') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

<div x-data="{ open: @js($err->has('date') || $err->has('reason') || $err->has('ends_at') || $err->has('starts_at')), full: @js((bool) old('full_day', true)) }" x-on:sf-open-exception.window="open = true" x-cloak>
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m03-exc-title">
            <form method="POST" action="{{ route('visits.availability.exceptions.store') }}" class="p-5" novalidate>
                @csrf
                <input type="hidden" name="branch_id" value="{{ $b->id }}">
                <h2 id="m03-exc-title" class="text-base font-bold font-display">{{ __('m03.availability.exc_dialog', ['branch' => $b->name]) }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('m03.availability.exc_hint') }}</p>
                @if ($err->any() && ($err->has('date') || $err->has('reason') || $err->has('ends_at') || $err->has('starts_at')))
                    <div class="mt-3 rounded-xl bg-red-100 px-3 py-2 text-sm text-red-700" role="alert">{{ collect($err->only(['date', 'starts_at', 'ends_at', 'reason']))->flatten()->implode(' • ') }}</div>
                @endif
                <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2">
                        <label for="m03-exc-date" class="sf-field-label">{{ __('m03.availability.exc_date') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                        <input id="m03-exc-date" type="date" name="date" required min="{{ now()->format('Y-m-d') }}" class="sf-input bidi-ltr" value="{{ old('date') }}">
                    </div>
                    <label class="sm:col-span-2 flex items-center gap-2 text-sm">
                        <input type="hidden" name="full_day" value="0">
                        <input type="checkbox" name="full_day" value="1" x-model="full"> {{ __('m03.availability.exc_full_day') }}
                    </label>
                    <div x-show="! full">
                        <label for="m03-exc-from" class="sf-field-label">{{ __('m03.availability.from') }}</label>
                        <input id="m03-exc-from" type="time" name="starts_at" class="sf-input bidi-ltr" :disabled="full" value="{{ old('starts_at') }}">
                    </div>
                    <div x-show="! full">
                        <label for="m03-exc-to" class="sf-field-label">{{ __('m03.availability.to') }}</label>
                        <input id="m03-exc-to" type="time" name="ends_at" class="sf-input bidi-ltr" :disabled="full" value="{{ old('ends_at') }}">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="m03-exc-reason" class="sf-field-label">{{ __('m03.availability.exc_reason') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                        <input id="m03-exc-reason" type="text" name="reason" maxlength="120" required class="sf-input" value="{{ old('reason') }}" placeholder="{{ __('m03.availability.exc_reason_placeholder') }}">
                    </div>
                </div>
                <div class="mt-5 flex items-center justify-end gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" @disabled(! $canWrite)>{{ __('m03.availability.exc_submit') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div x-data="{ open: @js($err->has('user_id') || $err->has('concurrent_capacity')), user: @js((string) old('user_id', '')) }" x-on:sf-open-coordinator.window="user = $event.detail.user; open = true" x-cloak>
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m03-coord-title">
            <form method="POST" action="{{ route('visits.availability.coordinators.store') }}" class="p-5">
                @csrf
                <input type="hidden" name="branch_id" value="{{ $b->id }}">
                <h2 id="m03-coord-title" class="text-base font-bold font-display">{{ __('m03.availability.coord_dialog', ['branch' => $b->name]) }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('m03.availability.coord_hint') }}</p>
                @if ($err->has('user_id') || $err->has('concurrent_capacity'))
                    <div class="mt-3 rounded-xl bg-red-100 px-3 py-2 text-sm text-red-700" role="alert">{{ collect($err->only(['user_id', 'concurrent_capacity']))->flatten()->implode(' • ') }}</div>
                @endif
                <label for="m03-coord-user" class="sf-field-label mt-4">{{ __('m03.availability.coord_user') }}</label>
                <select id="m03-coord-user" name="user_id" class="sf-input" x-model="user" required>
                    <option value="">—</option>
                    @foreach ($team as $member)
                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                    @endforeach
                </select>
                <label for="m03-coord-cap" class="sf-field-label mt-3">{{ __('m03.availability.coord_capacity') }}</label>
                <input id="m03-coord-cap" type="number" name="concurrent_capacity" min="1" max="20" required class="sf-input" value="{{ old('concurrent_capacity', 1) }}">
                <div class="mt-5 flex items-center justify-end gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" @disabled(! $canWrite)>{{ __('m03.availability.coord_submit') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
