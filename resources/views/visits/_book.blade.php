{{-- «حجز موعد» من التقويم — يعود إلى التقويم على يوم الموعد --}}
<div x-data="{ open: @js($errors->has('visit_form')) || new URLSearchParams(location.search).get('new') === '1' }" x-on:sf-open-book.window="open = true" x-cloak>
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="sf-book-title">
            <form method="POST" action="{{ route('visits.store') }}" class="p-5" novalidate>
                @csrf
                <input type="hidden" name="return" value="calendar">
                <input type="hidden" name="return_view" value="{{ $view ?? 'week' }}">

                <div class="flex items-start justify-between gap-3 mb-4">
                    <div>
                        <h2 id="sf-book-title" class="text-base font-bold font-display">{{ __('messages.visits.book.title') }}</h2>
                        <p class="mt-0.5 text-xs text-muted">{{ __('messages.visits.book.hint') }}</p>
                    </div>
                    <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                        <x-icon name="x" class="w-4 h-4" />
                    </button>
                </div>

                @if ($errors->has('visit_form'))
                    <div class="mb-4 rounded-xl bg-red-100 border border-red-500/30 px-3 py-2 text-sm text-red-700" role="alert">{{ $errors->first('visit_form') }}</div>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label for="book-lead" class="sf-field-label">{{ __('messages.visits.book.lead') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                        <select id="book-lead" name="opportunity_id" class="sf-input" required @error('opportunity_id') aria-invalid="true" @enderror>
                            <option value="">{{ $bookingLeads->isEmpty() ? __('messages.visits.book.no_leads') : __('messages.visits.book.choose_lead') }}</option>
                            @foreach ($bookingLeads as $lead)
                                <option value="{{ $lead->id }}" @selected((string) old('opportunity_id', $presetLead ?? '') === (string) $lead->id)>
                                    {{ $lead->contact_name }} — {{ __('messages.leads.list.child_line', ['name' => $lead->first_name]) }} · {{ $lead->phone }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="book-type" class="sf-field-label">{{ __('messages.visits.book.type') }}</label>
                        <select id="book-type" name="type" class="sf-input">
                            @foreach (\App\Services\VisitService::types() as $type)
                                <option value="{{ $type }}" @selected(old('type', 'school_visit') === $type)>{{ __('messages.visits.types.' . $type) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="book-when" class="sf-field-label">{{ __('messages.visits.book.when') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                        <input id="book-when" type="datetime-local" name="scheduled_at" required class="sf-input bidi-ltr" value="{{ old('scheduled_at') }}" @error('scheduled_at') aria-invalid="true" @enderror>
                    </div>
                    <div>
                        <label for="book-duration" class="sf-field-label">{{ __('messages.visits.book.duration') }}</label>
                        <input id="book-duration" type="number" name="duration_minutes" min="5" max="480" class="sf-input" value="{{ old('duration_minutes', $defaultDuration) }}">
                    </div>
                    <div>
                        <label for="book-coordinator" class="sf-field-label">{{ __('messages.visits.book.coordinator') }}</label>
                        <select id="book-coordinator" name="responsible_id" class="sf-input">
                            <option value="">{{ __('messages.visits.book.none') }}</option>
                            @foreach ($team as $member)
                                <option value="{{ $member->id }}" @selected((string) old('responsible_id', auth()->id()) === (string) $member->id)>{{ $member->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="book-location" class="sf-field-label">{{ __('messages.visits.book.location') }}</label>
                        <input id="book-location" type="text" name="location" maxlength="120" class="sf-input" value="{{ old('location') }}" placeholder="{{ __('messages.visits.book.location_placeholder') }}">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="book-notes" class="sf-field-label">{{ __('messages.visits.book.notes') }}</label>
                        <textarea id="book-notes" name="notes" rows="2" class="sf-input">{{ old('notes') }}</textarea>
                    </div>
                </div>

                <div class="mt-5 flex items-center justify-end gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.visits.book.save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
