{{-- S04 سياسة القبول (ص 65) — إصدار + قواعد + حقول النموذج الأساسية والإضافية. --}}
@php
    $versionBadge = $version
        ? '<span class="sf-badge badge-teal">'.e(__('m11.admissions.version_badge', ['v' => $version->version, 'date' => $version->effective_from->translatedFormat('j F Y')])).'</span>'
        : '<span class="sf-badge badge-gray">'.e(__('m11.admissions.no_version')).'</span>';
    $limit = $cap ?? $hardLimit;
    $atCap = $extraFields->count() >= $limit;
    $kinds = __('m11.admissions.kinds');
    $nextKind = fn ($k) => \App\Models\AdmissionFormField::KINDS[(array_search($k, \App\Models\AdmissionFormField::KINDS, true) + 1) % count(\App\Models\AdmissionFormField::KINDS)];
    $scopes = collect([null])->merge($branches->pluck('id'))->all();
    $nextScope = function ($current) use ($scopes) { $i = array_search($current, $scopes, true); return $scopes[($i === false ? 0 : $i + 1) % count($scopes)]; };
@endphp
<div class="m11-grid">
    <div class="space-y-4 min-w-0">
        @include('settings.pages._rowscard', ['cardTitle' => __('m11.rows.admissions.card'), 'badge' => $versionBadge])

        <section class="sf-card p-5" aria-labelledby="m11-base-fields">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 id="m11-base-fields" class="font-display font-semibold text-base">{{ __('m11.admissions.base_title') }}</h2>
                    <p class="text-xs text-muted mt-0.5 mb-0">{{ __('m11.admissions.base_hint') }}</p>
                </div>
                <x-badge color="gray">{{ __('m11.admissions.base_badge') }}</x-badge>
            </div>
            <div class="overflow-x-auto mt-3 border border-line rounded-xl">
                <table class="m11-table">
                    <thead><tr>@foreach (__('m11.admissions.base_cols') as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach ($baseFields as [$group, $field, $type, $rule])
                        <tr>
                            <td class="text-muted text-xs">{{ __('m11.admissions.groups.'.$group) }}</td>
                            <td class="font-semibold">{{ __('m11.admissions.base_fields.'.$field) }}</td>
                            <td>{{ $kinds[$type] ?? $type }}</td>
                            <td class="{{ $rule === 'optional' ? 'text-muted' : '' }}">{{ __('m11.admissions.rules.'.$rule) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-muted mt-3 mb-0 leading-relaxed">{{ __('m11.admissions.base_note') }}</p>
        </section>

        <section class="sf-card p-5" id="extra-fields" aria-labelledby="m11-extra-fields" x-data>
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 id="m11-extra-fields" class="font-display font-semibold text-base">{{ __('m11.admissions.extra_title') }}</h2>
                    <p class="text-xs text-muted mt-0.5 mb-0">{{ __('m11.admissions.extra_hint', ['n' => $extraFields->count()]) }}</p>
                </div>
                @if (! $canManage)
                    <button type="button" class="sf-btn sf-btn-primary" disabled title="{{ __('m11.no_manage_reason') }}">{{ __('m11.admissions.add_field') }}</button>
                @elseif ($atCap)
                    <button type="button" class="sf-btn sf-btn-primary" disabled title="{{ __('m11.admissions.at_cap', ['cap' => $limit]) }}">{{ __('m11.admissions.add_field') }}</button>
                @else
                    <button type="button" class="sf-btn sf-btn-primary" @click="$refs.dlg.showModal()" x-init="@js($errors->has('admission_field') || $errors->has('name')) && $nextTick(() => $refs.dlg.showModal())">{{ __('m11.admissions.add_field') }}</button>
                    <dialog x-ref="dlg" class="m11-dialog" aria-labelledby="m11-add-field">
                        <form method="POST" action="{{ route('settings.admissions.fields.store') }}" class="space-y-3">
                            @csrf
                            <h2 id="m11-add-field" class="font-display font-semibold text-base">{{ __('m11.admissions.add_field') }}</h2>
                            @if ($errors->has('admission_field'))<p class="sf-error-text" role="alert">{{ $errors->first('admission_field') }}</p>@endif
                            <div><label class="sf-label" for="af-name">{{ __('m11.admissions.field_name') }}</label><input id="af-name" name="name" class="sf-input" required maxlength="120" value="{{ old('name') }}"></div>
                            <div><label class="sf-label" for="af-kind">{{ __('m11.admissions.field_kind') }}</label>
                                <select id="af-kind" name="kind" class="sf-input">@foreach ($kinds as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                            <div><label class="sf-label" for="af-scope">{{ __('m11.admissions.field_scope') }}</label>
                                <select id="af-scope" name="branch_id" class="sf-input"><option value="">{{ __('m11.admissions.all_branches') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_required" value="0"><input type="checkbox" name="is_required" value="1" class="rounded border-line">{{ __('m11.admissions.field_required') }}</label>
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="visible_to_guardian" value="0"><input type="checkbox" name="visible_to_guardian" value="1" checked class="rounded border-line">{{ __('m11.admissions.field_guardian') }}</label>
                            <div><label class="sf-label" for="af-note">{{ __('m11.admissions.field_note') }}</label><input id="af-note" name="note" class="sf-input" maxlength="255"></div>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" class="sf-btn sf-btn-secondary" @click="$refs.dlg.close()">{{ __('m11.cancel') }}</button>
                                <button type="submit" class="sf-btn sf-btn-primary">{{ __('m11.save') }}</button>
                            </div>
                        </form>
                    </dialog>
                @endif
            </div>

            <div class="space-y-2.5 mt-3">
                @forelse ($extraFields as $f)
                    <div class="rounded-xl border border-line p-3.5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-semibold text-sm">{{ $f->name }}</div>
                                @if ($f->note)<div class="text-xs text-muted mt-0.5">{{ $f->note }}</div>@endif
                            </div>
                            @if ($canManage)
                                <form method="POST" action="{{ route('settings.admissions.fields.destroy', $f) }}" onsubmit="return confirm(@js(__('m11.admissions.confirm_delete', ['name' => $f->name])))">
                                    @csrf @method('DELETE')
                                    <button class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m11.admissions.delete') }}</button>
                                </form>
                            @else
                                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ __('m11.no_manage_reason') }}">{{ __('m11.admissions.delete') }}</button>
                            @endif
                        </div>
                        <div class="flex flex-wrap gap-2 mt-2.5">
                            @php
                                $chips = [
                                    ['kind', $nextKind($f->kind), __('m11.admissions.kind', ['v' => $kinds[$f->kind] ?? $f->kind]), null],
                                    ['is_required', $f->is_required ? 0 : 1, $f->is_required ? __('m11.admissions.required') : __('m11.admissions.optional'), $f->is_required],
                                    ['branch_id', $nextScope($f->branch_id), __('m11.admissions.scope', ['v' => $f->branch?->name ?? __('m11.admissions.all_branches')]), null],
                                    ['visible_to_guardian', $f->visible_to_guardian ? 0 : 1, __('m11.admissions.guardian_sees', ['v' => $f->visible_to_guardian ? __('m11.admissions.yes') : __('m11.admissions.no')]), $f->visible_to_guardian],
                                ];
                            @endphp
                            @foreach ($chips as [$attr, $next, $label, $pressed])
                                <form method="POST" action="{{ route('settings.admissions.fields.update', $f) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="{{ $attr }}" value="{{ $next }}">
                                    <button class="m11-opt" @if ($pressed !== null) aria-pressed="{{ $pressed ? 'true' : 'false' }}" @endif @disabled(! $canManage) @if (! $canManage) title="{{ __('m11.no_manage_reason') }}" @endif>{{ $label }}</button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <div class="m11-empty py-6!">
                        <h3>{{ __('m11.admissions.extra_empty') }}</h3>
                        <p>{{ __('m11.admissions.extra_empty_hint') }}</p>
                    </div>
                @endforelse
            </div>
            @if ($atCap)
                <p class="text-xs text-amber-700 mt-2">{{ __('m11.admissions.at_cap', ['cap' => $limit]) }}</p>
            @endif
            @if ($cap === null)
                <p class="text-[11px] text-muted mt-2">{{ __('m11.admissions.cap_pending', ['n' => $hardLimit]) }}</p>
            @endif
            <p class="text-xs text-muted mt-3 mb-0 leading-relaxed">{{ __('m11.admissions.extra_note') }}</p>
            <p class="text-[11px] text-muted mt-1 mb-0">{{ __('m11.admissions.fields_not_in_form') }}</p>
        </section>

        <section class="sf-card overflow-hidden" aria-labelledby="m11-policy-impact">
            <div class="p-5 pb-1">
                <h2 id="m11-policy-impact" class="font-display font-semibold text-base">{{ __('m11.admissions.impact_title') }}</h2>
                @foreach (__('m11.admissions.impact') as $i => [$k, $v])
                    <div class="m11-row">
                        <div><div class="font-medium text-sm">{{ $k }}</div><div class="text-xs text-muted">{{ $v }}</div></div>
                        @if ($i > 0)
                            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ __('m11.admissions.impact_reason') }}">{{ $i === 1 ? __('m11.admissions.impact_choose') : __('m11.admissions.impact_configure') }}</button>
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="m11-warn"><x-icon name="alert" class="w-4 h-4 shrink-0" />{{ __('m11.admissions.impact_warning') }}</div>
        </section>
    </div>
    <aside class="space-y-4">
        @include('settings.pages._aside', ['title' => __('m11.admissions.version_title'), 'kv' => [
            [__('m11.admissions.version_current'), e($version ? __('m11.admissions.version_value', ['v' => $version->version, 'date' => $version->effective_from->translatedFormat('j F Y')]) : __('m11.admissions.no_version'))],
            [__('m11.admissions.version_scope'), e(__('m11.admissions.version_scope_value', ['year' => $currentYear?->name ?? '—']))],
            [__('m11.admissions.version_by'), e($version?->author?->name ?? __('m11.admissions.version_by_pending'))],
        ], 'text' => __('m11.admissions.version_note')])
        <section class="sf-card p-5">
            <h2 class="font-display font-semibold text-[15px]">{{ __('m11.admissions.generates_title') }}</h2>
            @foreach (__('m11.admissions.generates') as [$k, $v])
                <div class="m11-kv"><span class="text-muted">{{ $k }}</span><span class="font-medium">{{ $v }}</span></div>
            @endforeach
            <button type="button" class="sf-btn sf-btn-secondary w-full mt-3" disabled title="{{ __('m11.admissions.generates_reason') }}">{{ __('m11.admissions.generates_cta') }}</button>
            <p class="text-[11px] text-muted mt-1.5 mb-0">{{ __('m11.admissions.generates_reason') }}</p>
        </section>
        @include('settings.pages._aside', ['title' => __('m11.admissions.no_assume_title'), 'text' => __('m11.admissions.no_assume_text')])
    </aside>
</div>
