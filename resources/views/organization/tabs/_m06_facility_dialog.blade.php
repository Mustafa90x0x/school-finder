{{-- نافذة عنصر مرافق/خدمات (إضافة/تحديث) — $facility null للإضافة. القواعد في OrgProfileController::facilityRules. --}}
@php
    $s = fn (string $key, array $r = []) => __('m06.services.' . $key, $r);
    $isNew = $facility === null;
    $bag = $isNew ? $errors : $errors->getBag('m06_facility_' . $facility->id);
    $useOld = $isNew ? $errors->has('facility_form') : $bag->any();
    $val = fn (string $f, $default = null) => $useOld ? old($f, $default) : ($facility?->{$f} ?? $default);
    $selectedBranches = array_map('intval', (array) ($useOld ? old('branch_ids', []) : ($facility?->branch_ids ?? [])));
    $uid = $isNew ? 'new' : $facility->id;
@endphp
<div x-cloak x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
    <div class="sf-modal-panel !max-w-2xl" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m06-fd-{{ $uid }}">
        <form method="POST" action="{{ $isNew ? route('organization.facilities.store') : route('organization.facilities.update', $facility) }}" class="p-5 m06-fld" x-data="{ status: @js($val('status', 'active')) }">
            @csrf
            @unless ($isNew) @method('PATCH') @endunless
            <div class="flex items-center justify-between mb-3">
                <h2 id="m06-fd-{{ $uid }}" class="m06-title">{{ $isNew ? $s('new_title') : $s('edit_title', ['name' => $facility->name]) }}</h2>
                <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('m06.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
            </div>
            @if ($isNew ? $errors->has('facility_form') : $bag->any())
                <p class="mb-3 rounded-lg bg-red-100 px-3 py-2 text-sm text-red-700" role="alert">{{ $isNew ? $errors->first('facility_form') : collect($bag->all())->implode(' • ') }}</p>
            @endif
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div class="sm:col-span-2"><label for="f-name-{{ $uid }}">{{ $s('f_name') }}</label><input id="f-name-{{ $uid }}" name="name" value="{{ $val('name') }}" required></div>
                <div>
                    <label for="f-kind-{{ $uid }}">{{ $s('f_kind') }}</label>
                    <select id="f-kind-{{ $uid }}" name="kind" required>
                        @foreach (config('m06.facility_kinds') as $k)
                            <option value="{{ $k }}" @selected($val('kind', 'facility') === $k)>{{ $s('kinds.' . $k) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="f-type-{{ $uid }}">{{ $s('f_type') }}</label>
                    <select id="f-type-{{ $uid }}" name="type" required>
                        @foreach ($facilityTypes as $key => $label)
                            <option value="{{ $key }}" @selected($val('type') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="f-status-{{ $uid }}">{{ $s('f_status') }}</label>
                    <select id="f-status-{{ $uid }}" name="status" x-model="status" required>
                        @foreach (['active', 'maintenance', 'unavailable'] as $st)
                            <option value="{{ $st }}">{{ $s('status.' . $st) }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="status === 'active'">
                    <label for="f-note-{{ $uid }}">{{ $s('f_status_note') }}</label>
                    <input id="f-note-{{ $uid }}" name="status_note" value="{{ $val('status_note') }}" aria-describedby="f-note-h-{{ $uid }}">
                    <div class="hint" id="f-note-h-{{ $uid }}">{{ $s('f_status_note_hint') }}</div>
                </div>
                <fieldset class="sm:col-span-2">
                    <legend class="m06-lbl">{{ $s('f_branches') }}</legend>
                    <div class="flex flex-wrap gap-x-4 gap-y-2">
                        @foreach ($branches as $br)
                            @php $locked = $scopeIds !== null && ! in_array($br->id, $scopeIds, true); @endphp
                            <label class="inline-flex items-center gap-2 text-sm !mb-0 !font-normal {{ $locked ? 'text-muted' : '' }}" @if ($locked) title="{{ __('m06.branch_out_of_scope') }}" @endif>
                                <input type="checkbox" name="branch_ids[]" value="{{ $br->id }}" class="w-4 h-4 accent-primary" @checked(in_array($br->id, $selectedBranches, true)) @disabled($locked)>
                                {{ $br->name }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div><label for="f-cap-{{ $uid }}">{{ $s('f_capacity') }}</label><input id="f-cap-{{ $uid }}" type="number" min="0" name="capacity" value="{{ $val('capacity') }}"></div>
                <div><label for="f-notes-{{ $uid }}">{{ $s('f_notes') }}</label><input id="f-notes-{{ $uid }}" name="notes" value="{{ $val('notes') }}"></div>
            </div>
            <div class="flex justify-end gap-2 mt-4">
                <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('m06.cancel') }}</button>
                <button type="submit" class="sf-btn sf-btn-primary">{{ __('m06.save') }}</button>
            </div>
        </form>
    </div>
</div>
