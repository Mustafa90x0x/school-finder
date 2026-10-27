{{-- نافذة برنامج (إضافة/تحرير) — $program null للإضافة. الحقول من OrgProfileController::programRules. --}}
@php
    $p = fn (string $key, array $r = []) => __('m06.programs.' . $key, $r);
    $isNew = $program === null;
    $bag = $isNew ? $errors : $errors->getBag('m06_program_' . $program->id);
    $useOld = $isNew ? $errors->has('program_form') : $bag->any();
    $val = fn (string $f, $default = null) => $useOld ? old($f, $default) : ($program?->{$f} ?? $default);
    $selectedBranches = array_map('intval', (array) ($useOld ? old('branch_ids', []) : ($program?->branch_ids ?? [])));
    $grades = $useOld ? old('grades') : implode('، ', (array) ($program?->grades ?? []));
    $uid = $isNew ? 'new' : $program->id;
@endphp
<div x-cloak x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
    <div class="sf-modal-panel !max-w-2xl" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m06-pd-{{ $uid }}">
        <form method="POST" action="{{ $isNew ? route('organization.programs.store') : route('organization.programs.update', $program) }}" class="p-5 m06-fld">
            @csrf
            @unless ($isNew) @method('PATCH') @endunless
            <div class="flex items-center justify-between mb-3">
                <h2 id="m06-pd-{{ $uid }}" class="m06-title">{{ $isNew ? $p('new_title') : $p('edit_title', ['name' => $program->name]) }}</h2>
                <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('m06.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
            </div>
            @if ($isNew ? $errors->has('program_form') : $bag->any())
                <p class="mb-3 rounded-lg bg-red-100 px-3 py-2 text-sm text-red-700" role="alert">{{ $isNew ? $errors->first('program_form') : collect($bag->all())->implode(' • ') }}</p>
            @endif
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div class="sm:col-span-2"><label for="p-name-{{ $uid }}">{{ $p('f_name') }}</label><input id="p-name-{{ $uid }}" name="name" value="{{ $val('name') }}" required></div>
                <div>
                    <label for="p-stage-{{ $uid }}">{{ $p('f_stage') }}</label>
                    <select id="p-stage-{{ $uid }}" name="stage" required>
                        @foreach ($stages as $stage)
                            <option value="{{ $stage }}" @selected($val('stage') === $stage)>{{ __('messages.org.stages.' . $stage) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="p-status-{{ $uid }}">{{ $p('f_status') }}</label>
                    <select id="p-status-{{ $uid }}" name="admission_status" required>
                        @foreach (array_keys(config('m06.admission_statuses')) as $st)
                            <option value="{{ $st }}" @selected($val('admission_status', 'open') === $st)>{{ $p('statuses.' . $st) }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label for="p-cur-{{ $uid }}">{{ $p('f_curriculum') }}</label><input id="p-cur-{{ $uid }}" name="curriculum" value="{{ $val('curriculum') }}"></div>
                <div>
                    <label for="p-online-{{ $uid }}">{{ $p('f_online') }}</label>
                    <div class="hint" id="p-online-h-{{ $uid }}">{{ $p('f_online_hint') }}</div>
                    <select id="p-online-{{ $uid }}" name="online_application_enabled" aria-describedby="p-online-h-{{ $uid }}">
                        <option value="" @selected($val('online_application_enabled') === null)>{{ $p('online_states.unpublished') }}</option>
                        <option value="1" @selected($val('online_application_enabled') === true)>{{ $p('online_states.enabled') }}</option>
                        <option value="0" @selected($val('online_application_enabled') === false)>{{ $p('online_states.disabled') }}</option>
                    </select>
                </div>
                <div><label for="p-lang-{{ $uid }}">{{ $p('f_languages') }}</label><input id="p-lang-{{ $uid }}" name="languages" value="{{ $val('languages') }}" aria-describedby="p-lang-h-{{ $uid }}"><div class="hint" id="p-lang-h-{{ $uid }}">{{ $p('f_languages_hint') }}</div></div>
                <div class="sm:col-span-2"><label for="p-gr-{{ $uid }}">{{ $p('f_grades') }}</label><input id="p-gr-{{ $uid }}" name="grades" value="{{ $grades }}" aria-describedby="p-gr-h-{{ $uid }}"><div class="hint" id="p-gr-h-{{ $uid }}">{{ $p('f_grades_hint') }}</div></div>
                <fieldset class="sm:col-span-2">
                    <legend class="m06-lbl">{{ $p('f_branches') }}</legend>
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
                <div class="sm:col-span-2"><label for="p-desc-{{ $uid }}">{{ $p('f_description') }}</label><textarea id="p-desc-{{ $uid }}" name="description" rows="3">{{ $val('description') }}</textarea></div>
                <div class="sm:col-span-2"><label for="p-desc-en-{{ $uid }}">{{ $p('f_description_en') }}</label><textarea id="p-desc-en-{{ $uid }}" name="description_en" rows="2" dir="ltr">{{ $val('description_en') }}</textarea></div>
                <label class="sm:col-span-2 inline-flex items-center gap-2 text-sm !font-normal">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="w-4 h-4 accent-primary" @checked((bool) $val('is_active', true))>
                    {{ $p('f_active') }}
                </label>
            </div>
            <div class="flex justify-end gap-2 mt-4">
                <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('m06.cancel') }}</button>
                <button type="submit" class="sf-btn sf-btn-primary">{{ __('m06.save') }}</button>
            </div>
        </form>
    </div>
</div>
