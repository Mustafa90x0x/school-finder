{{--
    M09 S03 نطاق الوصول (ص 55). ملخص النطاق من التعيينات الفعلية، و«اختبار عرض الدور» (قراءة صرفة —
    لا يمنح المختبِر شيئاً)، وإدارة التعيينات (عضو · دور · فروع) مع كشف تعارض التحرير المتزامن.
    ما ليس في النظام بعد (تقييد «المسندة إليه فقط»، إخفاء حقول بعينها) معروض كقرار معلق وزر «ضبط» معطّل بسببه.
--}}
@php
    $branchNames = $summary['branches']->pluck('name', 'id');
    $scopeNames = fn ($s) => $s === null ? __('m09m10.common.all_branches') : collect($s)->map(fn ($id) => $branchNames[$id] ?? '#'.$id)->implode(' · ');
    $conflictId = old('_assignment');
    $conflict = $errors->has('scope_conflict') && $conflictId ? $assignments->firstWhere('id', (int) $conflictId) : null;
@endphp

@if ($errors->has('scope_form') && ! $errors->has('scope_conflict'))
    <div class="mt-4 rounded-xl border border-red-100 bg-red-100 px-4 py-2.5 text-sm text-red-700" role="alert">{{ $errors->first('scope_form') }}</div>
@endif

@if ($errors->has('scope_conflict'))
    <section class="mt-4 sf-card border-red-100 px-5 py-4" role="alert">
        <div class="flex flex-wrap items-center gap-3">
            <span class="sf-badge badge-red">{{ __('m09m10.scope.conflict_title') }}</span>
            <p class="flex-1 text-[13px]">{{ __('m09m10.scope.conflict_body') }}</p>
            <a href="{{ route('team.index', ['tab' => 'scope']) }}#assignments" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m09m10.scope.conflict_reload') }}</a>
        </div>
        @if ($conflict)
            <div class="mt-3 grid gap-3 md:grid-cols-2 text-xs">
                <div class="rounded-lg bg-[#FAF8F4] px-3 py-2"><span class="font-semibold">{{ __('m09m10.scope.conflict_saved') }}</span> {{ $conflict->role?->name }} · {{ $scopeNames($conflict->branch_scope) }}</div>
                <div class="rounded-lg bg-[#FAF8F4] px-3 py-2"><span class="font-semibold">{{ __('m09m10.scope.conflict_yours') }}</span> {{ $roles->firstWhere('id', (int) old('role_id'))?->name }} · {{ old('branches._all') ? __('m09m10.common.all_branches') : collect(old('branches', []))->keys()->map(fn ($id) => $branchNames[$id] ?? '#'.$id)->implode(' · ') }}</div>
            </div>
        @endif
    </section>
@endif

<div class="flex flex-col xl:flex-row gap-5 items-start pt-5">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        {{-- ملخص النطاق --}}
        <x-m09m10.side-card :title="__('m09m10.scope.title')">
            <x-slot name="action">
                @if ($can['scope'])
                    <a href="#assignments" class="sf-btn sf-btn-secondary sf-btn-sm"><x-icon name="edit" class="w-3.5 h-3.5" />{{ __('m09m10.scope.edit') }}</a>
                @else
                    <x-action-button variant="secondary" size="sm" :disabled="true" :reason="\App\Support\M09M10\Access::reason('scope')" reason-display="hidden">{{ __('m09m10.scope.edit') }}</x-action-button>
                @endif
            </x-slot>
            @php
                $rowsDef = [
                    ['organization', $summary['all']->isEmpty() && $summary['limited']->isEmpty() ? __('m09m10.scope.org_none') : __('m09m10.scope.org_summary', ['all' => $summary['all']->map(fn ($a) => $a->user?->name.' ('.$a->role?->name.')')->unique()->implode('، ') ?: '—', 'limited' => $summary['limited']->map(fn ($a) => $a->user?->name.' ('.$a->role?->name.')')->unique()->implode('، ') ?: '—']), 'link'],
                    ['branches', __('m09m10.scope.branches_summary', ['branches' => $summary['branches']->pluck('name')->implode(' · ') ?: '—']), 'link'],
                    ['records', __('m09m10.scope.records_summary'), 'pending:'.__('m09m10.scope.records_pending')],
                    ['sensitive', __('m09m10.scope.sensitive_summary'), 'pending:'.__('m09m10.scope.sensitive_pending')],
                    ['export', __('m09m10.scope.export_summary', ['roles' => $summary['export_roles']->pluck('name')->implode('، ') ?: __('m09m10.scope.export_none')]), 'roles'],
                ];
            @endphp
            <div class="mt-2">
                @foreach ($rowsDef as [$key, $text, $mode])
                    <div class="flex items-center justify-between gap-4 py-3 border-b border-[#EEEBE4]">
                        <div class="min-w-0">
                            <div class="text-[13px] font-semibold">{{ __('m09m10.scope.rows.'.$key) }}</div>
                            <div class="text-xs text-muted mt-0.5">{{ $text }}</div>
                            @if (str_starts_with($mode, 'pending:'))
                                <div class="text-xs text-muted mt-0.5">{{ substr($mode, 8) }}</div>
                            @endif
                        </div>
                        @if (str_starts_with($mode, 'pending:'))
                            <x-action-button variant="secondary" size="sm" :disabled="true" :reason="substr($mode, 8)" reason-display="hidden">{{ __('m09m10.scope.adjust') }}</x-action-button>
                        @elseif ($mode === 'roles')
                            <a href="{{ route('team.index', ['tab' => 'roles']) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m09m10.scope.adjust') }}</a>
                        @elseif ($can['scope'])
                            <a href="#assignments" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m09m10.scope.adjust') }}</a>
                        @else
                            <x-action-button variant="secondary" size="sm" :disabled="true" :reason="\App\Support\M09M10\Access::reason('scope')" reason-display="hidden">{{ __('m09m10.scope.adjust') }}</x-action-button>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-m09m10.side-card>

        {{-- اختبار عرض الدور --}}
        <section id="role-tester" class="sf-card px-5 py-[18px]" aria-labelledby="m09-tester-h">
            <h2 id="m09-tester-h" class="font-display text-[15px] font-semibold">{{ __('m09m10.scope.tester.title') }}</h2>
            <p class="text-xs text-muted mt-1">{{ __('m09m10.scope.tester.hint') }}</p>
            <form method="GET" action="{{ route('team.index') }}#role-tester" class="mt-4 grid gap-4 md:grid-cols-2" x-data>
                <input type="hidden" name="tab" value="scope">
                <div>
                    <label for="t-role" class="sf-label">{{ __('m09m10.scope.tester.role') }}</label>
                    <select id="t-role" name="test_role" class="sf-input w-full" @change="$el.form.submit()">
                        @foreach ($roles as $r)
                            <option value="{{ $r->id }}" @selected($testRole?->id === $r->id)>{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="t-branch" class="sf-label">{{ __('m09m10.scope.tester.branch') }}</label>
                    <select id="t-branch" name="test_branch" class="sf-input w-full" @change="$el.form.submit()">
                        <option value="">{{ __('m09m10.scope.tester.all') }}</option>
                        @foreach ($branches as $b)
                            <option value="{{ $b->id }}" @selected($testBranch?->id === $b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m09m10.scope.tester.run') }}</button></noscript>
            </form>
            @if ($simulation)
                <div class="mt-4 rounded-xl bg-[#FAF8F4] px-4 py-3" aria-live="polite">
                    <div class="text-xs font-semibold">{{ __('m09m10.scope.tester.result') }}</div>
                    @foreach ($simulation['rows'] as $row)
                        <x-m09m10.kv :k="__('m09m10.scope.tester.rows.'.$row['key'])">{{ $row['value'] }}</x-m09m10.kv>
                    @endforeach
                    <x-m09m10.kv :k="__('m09m10.scope.tester.modules')" class="!border-b-0">
                        <span>{{ implode(' · ', $simulation['module_names'] ?? []) ?: __('m09m10.scope.tester.no_modules') }}</span>
                    </x-m09m10.kv>
                </div>
            @endif
        </section>

        {{-- التعيينات --}}
        <section id="assignments" class="sf-card overflow-hidden" aria-labelledby="m09-assign-h">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <h2 id="m09-assign-h" class="font-display text-[15px] font-semibold">{{ __('m09m10.scope.assignments_title') }}</h2>
                @if ($can['scope'])
                    <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('open-modal', 'm09-scope-add')"><x-icon name="plus" class="w-4 h-4" />{{ __('m09m10.scope.add') }}</button>
                @else
                    <x-action-button size="sm" icon="plus" :disabled="true" :reason="\App\Support\M09M10\Access::reason('scope')" reason-display="hidden">{{ __('m09m10.scope.add') }}</x-action-button>
                @endif
            </div>
            @if ($assignments->isEmpty())
                <x-state-empty icon="shield" :title="__('m09m10.scope.assignments_empty')" :hint="__('m09m10.scope.assignments_empty_hint')" />
            @else
                <div class="relative overflow-x-auto">
                    <table class="sf-table">
                        <thead><tr>
                            <th scope="col" class="!px-5">{{ __('m09m10.scope.cols.member') }}</th>
                            <th scope="col">{{ __('m09m10.scope.cols.role') }}</th>
                            <th scope="col">{{ __('m09m10.scope.cols.branches') }}</th>
                            <th scope="col"><span class="sr-only">{{ __('m09m10.common.actions') }}</span></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($assignments as $a)
                                <tr>
                                    <td class="!px-5">
                                        <span class="font-semibold">{{ $a->user?->name }}</span>
                                        @unless ($a->user?->is_active)<span class="sf-badge badge-gray ms-1">{{ __('m09m10.members.statuses.'.($a->user?->membershipStatus() ?? 'suspended')) }}</span>@endunless
                                    </td>
                                    <td>{{ $a->role?->name }}</td>
                                    <td>{{ $scopeNames($a->branch_scope) }}</td>
                                    <td class="whitespace-nowrap">
                                        <div class="flex justify-end gap-1.5">
                                            @if ($can['scope'])
                                                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch('open-modal', 'm09-scope-{{ $a->id }}')">{{ __('m09m10.common.edit') }}</button>
                                                <form method="POST" action="{{ route('team.scopes.destroy', $a) }}" onsubmit="return confirm(@js(__('m09m10.scope.remove').'؟'))">@csrf @method('DELETE')<button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm text-red-700">{{ __('m09m10.scope.remove') }}</button></form>
                                            @else
                                                <x-action-button variant="secondary" size="sm" :disabled="true" :reason="\App\Support\M09M10\Access::reason('scope')" reason-display="hidden">{{ __('m09m10.common.edit') }}</x-action-button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <aside class="w-full xl:w-[340px] shrink-0 flex flex-col gap-4" aria-label="{{ __('m09m10.common.rules') }}">
        <x-m09m10.side-card :title="__('m09m10.scope.side.check_title')">
            <x-m09m10.note>{{ __('m09m10.scope.side.check_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.scope.side.sensitive_title')">
            <x-m09m10.kv :k="__('m09m10.scope.side.display')">{{ __('m09m10.scope.side.display_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.scope.side.in_export')">{{ __('m09m10.scope.side.in_export_v') }}</x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.scope.side.sensitive_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.scope.side.move_title')">
            <x-m09m10.note>{{ __('m09m10.scope.side.move_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
    </aside>
</div>

@if ($can['scope'])
    {{-- إسناد جديد: branches[_all]=1 إشارة «كل الفروع» الصريحة (ScopeAssignmentRequest). --}}
    <x-m09m10.dialog name="m09-scope-add" maxWidth="lg">
        <form method="POST" action="{{ route('team.scopes.store') }}" class="p-6 space-y-4" x-data="{ all: false }">
            @csrf
            <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.scope.add') }}</h2>
            <x-form-field name="user_id" type="select" :label="__('m09m10.scope.member')" required placeholder="—" :options="$members->where('is_active', true)->pluck('name', 'id')->all()" />
            <x-form-field name="role_id" type="select" :label="__('m09m10.scope.cols.role')" required placeholder="—" :options="$roles->pluck('name', 'id')->all()" />
            @include('team.tabs._scope_branches', ['current' => []])
            <div class="flex justify-end gap-2">
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.save') }}</button>
            </div>
        </form>
    </x-m09m10.dialog>

    @foreach ($assignments as $a)
        <x-m09m10.dialog name="m09-scope-{{ $a->id }}" maxWidth="lg">
            <form method="POST" action="{{ route('team.scopes.update', $a) }}" class="p-6 space-y-4"
                  x-data="{ all: @js($a->branch_scope === null), dirty: false }" @change="dirty = true" @reset="dirty = false; all = @js($a->branch_scope === null)">
                @csrf @method('PATCH')
                <input type="hidden" name="expected_updated_at" value="{{ $a->updated_at?->toIso8601String() }}">
                <input type="hidden" name="_assignment" value="{{ $a->id }}">
                <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.scope.edit_title', ['name' => $a->user?->name]) }}</h2>
                <x-form-field name="role_id" type="select" :label="__('m09m10.scope.cols.role')" required :value="$a->role_id" :options="$roles->pluck('name', 'id')->all()" />
                @include('team.tabs._scope_branches', ['current' => $a->branch_scope])
                <div x-show="dirty" x-cloak class="rounded-xl border border-amber-100 bg-amber-100/60 px-3 py-2 flex flex-wrap items-center gap-2">
                    <span class="sf-badge badge-amber">{{ __('m09m10.scope.dirty_title') }}</span>
                    <span class="text-xs flex-1">{{ __('m09m10.scope.dirty_body') }}</span>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="reset" class="sf-btn sf-btn-secondary sf-btn-sm" :disabled="! dirty">{{ __('m09m10.scope.undo') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m09m10.scope.save') }}</button>
                </div>
            </form>
        </x-m09m10.dialog>
    @endforeach
@endif
