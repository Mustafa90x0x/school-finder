{{-- إضافة سطر سعة + تفاصيل السطر (المرحلة · القائمون · السعة باستثناء موثق). --}}
<div x-data="{ open: {{ $errors->has('capacity_form') && ! old('_capacity_id') ? 'true' : 'false' }} }" x-on:sf-open-capacity-add.window="open = true" x-cloak>
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m05-cap-add-title">
            <form method="POST" action="{{ route('seats.capacities.store') }}" class="p-5">
                @csrf
                <div class="flex items-center justify-between mb-4">
                    <h2 id="m05-cap-add-title" class="text-sm font-semibold font-display">{{ __('messages.seats.capacity_add') }}</h2>
                    <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                </div>
                @if ($errors->has('capacity_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('capacity_form') }}</div>
                @endif
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="m05-cb" class="sf-label">{{ __('messages.seats.col_branch') }} *</label>
                        <select id="m05-cb" name="branch_id" class="sf-input w-full" required>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="m05-cy" class="sf-label">{{ __('messages.seats.col_year') }} *</label>
                        <select id="m05-cy" name="academic_year_id" class="sf-input w-full" required>
                            @foreach ($years as $year)
                                <option value="{{ $year->id }}" @selected(old('academic_year_id', $filterYear) == $year->id)>{{ $year->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="m05-cs" class="sf-label">{{ __('m05.f.stage') }}</label>
                        <select id="m05-cs" name="stage" class="sf-input w-full">
                            <option value="">{{ __('m05.stages.none') }}</option>
                            @foreach ($stages as $s)
                                <option value="{{ $s }}" @selected(old('stage') === $s)>{{ __('m05.stages.'.$s) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="m05-cg" class="sf-label">{{ __('messages.seats.col_grade') }} *</label>
                        <input id="m05-cg" name="grade" list="m05-grades" class="sf-input w-full" value="{{ old('grade') }}" required maxlength="80">
                        <datalist id="m05-grades">
                            @foreach ($grades as $grade)<option value="{{ $grade }}"></option>@endforeach
                        </datalist>
                    </div>
                    <div>
                        <label for="m05-ca" class="sf-label">{{ __('messages.seats.field_approved') }} *</label>
                        <input id="m05-ca" type="number" min="0" name="approved" class="sf-input w-full" value="{{ old('approved') }}" required>
                    </div>
                    <div>
                        <label for="m05-cc" class="sf-label">{{ __('m05.matrix.continuing') }}</label>
                        <input id="m05-cc" type="number" min="0" name="continuing" class="sf-input w-full" value="{{ old('continuing', 0) }}">
                        <p class="sf-hint">{{ __('m05.matrix.continuing_hint') }}</p>
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('messages.common.save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div x-data="{ open: false, id: null, approved: 0, stage: '', continuing: 0 }"
     x-on:sf-open-capacity-edit.window="open = true; id = $event.detail.id; approved = $event.detail.approved; stage = $event.detail.stage ?? ''; continuing = $event.detail.continuing ?? 0" x-cloak>
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m05-cap-edit-title">
            <form method="POST" :action="@js(route('seats.capacities.update', ['capacity' => '__ID__'])).replace('__ID__', id)" class="p-5">
                @csrf
                @method('PATCH')
                <div class="flex items-center justify-between mb-4">
                    <h2 id="m05-cap-edit-title" class="text-sm font-semibold font-display">{{ __('m05.matrix.row_details') }}</h2>
                    <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="m05-ea" class="sf-label">{{ __('messages.seats.field_approved') }}</label>
                        <input id="m05-ea" type="number" min="0" name="approved" class="sf-input w-full" x-model="approved" required>
                    </div>
                    <div>
                        <label for="m05-ec" class="sf-label">{{ __('m05.matrix.continuing') }}</label>
                        <input id="m05-ec" type="number" min="0" name="continuing" class="sf-input w-full" x-model="continuing">
                    </div>
                    <div>
                        <label for="m05-es" class="sf-label">{{ __('m05.f.stage') }}</label>
                        <select id="m05-es" name="stage" class="sf-input w-full" x-model="stage">
                            <option value="">{{ __('m05.stages.none') }}</option>
                            @foreach ($stages as $s)<option value="{{ $s }}">{{ __('m05.stages.'.$s) }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="mt-3">
                    <label for="m05-en" class="sf-label">{{ __('messages.seats.exception_note_label') }}</label>
                    <textarea id="m05-en" name="exception_note" rows="2" class="sf-input w-full"></textarea>
                    <p class="sf-hint">{{ __('m05.matrix.exception_hint') }}</p>
                </div>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('messages.common.save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
