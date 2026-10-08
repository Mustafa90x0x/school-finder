{{--
    M09 S02 الأدوار (ص 54). الأعضاء النشطون لكل دور من التعيينات الفعلية؛ «النطاق المعتاد» = وصف الدور.
    «الصلاحيات» يفتح المحرر مع مراجعة الأثر قبل الحفظ (يُضاف/يُزال/الأعضاء المتأثرون — من الخادم)،
    و«أثر التغيير» يعرض من يحمل الدور الآن وآخر تغييراته المسجّلة.
--}}
@php
    $levels = \App\Services\TeamService::levels();
    $extraKeys = ['m09.roles.manage', 'm09.members.manage', 'm09.scope.manage', 'm09.audit.view', 'm11.settings.manage'];
    $catalogKeys = $permissionCatalog->flatten(1)->keyBy('key');
    $custom = $roles->reject(fn ($r) => $isProtected($r));
@endphp

@if ($errors->has('role_form') || $errors->has('permissions'))
    <div class="mt-4 rounded-xl border border-red-100 bg-red-100 px-4 py-2.5 text-sm text-red-700" role="alert">{{ $errors->first('role_form') ?: $errors->first('permissions') }}</div>
@endif

<div class="flex flex-col xl:flex-row gap-5 items-start pt-5">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">

        @if ($impactRole)
            <section id="impact" class="sf-card px-5 py-[18px]" aria-labelledby="m09-impact-h">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="m09-impact-h" class="font-display text-[15px] font-semibold">{{ __('m09m10.roles.impact_panel.title', ['name' => $impactRole->name]) }}</h2>
                    <a href="{{ route('team.index', ['tab' => 'roles']) }}" class="sf-btn sf-btn-ghost sf-btn-sm">{{ __('m09m10.common.close') }}</a>
                </div>
                <div class="mt-3 grid gap-4 md:grid-cols-2">
                    <div>
                        <h3 class="text-xs font-semibold text-muted">{{ __('m09m10.roles.impact_panel.holders') }} <span class="bidi-ltr">({{ $impactHolders->count() }})</span></h3>
                        @forelse ($impactHolders as $h)
                            <div class="py-1.5 text-[13px] border-b border-[#EEEBE4]">{{ $h->name }} <span class="text-[11px] text-muted bidi-ltr">{{ $h->email }}</span></div>
                        @empty
                            <p class="mt-2 text-xs text-muted">{{ __('m09m10.roles.impact_panel.none') }}</p>
                        @endforelse
                    </div>
                    <div>
                        <h3 class="text-xs font-semibold text-muted">{{ __('m09m10.roles.impact_panel.keys', ['n' => $impactRole->key === 'super-admin' ? $catalogKeys->count() : $impactRole->permissions->count()]) }}</h3>
                        <div class="mt-2 flex flex-wrap gap-1">
                            @foreach (($impactRole->key === 'super-admin' ? $catalogKeys->keys() : $impactRole->permissions->pluck('key'))->sort() as $k)
                                <span class="sf-badge badge-gray bidi-ltr">{{ $k }}</span>
                            @endforeach
                        </div>
                        <h3 class="mt-4 text-xs font-semibold text-muted">{{ __('m09m10.roles.impact_panel.history') }}</h3>
                        @forelse ($impactHistory as $log)
                            <div class="py-1.5 text-xs border-b border-[#EEEBE4]">{{ $log->created_at?->translatedFormat('j F H:i') }} · {{ $log->user?->name ?? __('m09m10.audit.system') }} · {{ \App\Services\Team\AuditTrailService::actionLabel($log->action) }}</div>
                        @empty
                            <p class="mt-2 text-xs text-muted">{{ __('m09m10.roles.impact_panel.no_history') }}</p>
                        @endforelse
                    </div>
                </div>
            </section>
        @endif

        <section class="sf-card overflow-hidden" aria-labelledby="m09-roles-h">
            <h2 id="m09-roles-h" class="sr-only">{{ __('messages.team.tabs.roles') }}</h2>
            <x-m09m10.strip>{{ __('m09m10.roles.strip') }}</x-m09m10.strip>

            @if ($custom->isEmpty() && $roles->isEmpty())
                <x-state-empty icon="shield" :title="__('m09m10.roles.empty_title')" :hint="__('m09m10.roles.empty_hint')" />
            @else
                <div class="relative overflow-x-auto">
                    <table class="sf-table">
                        <thead>
                            <tr>
                                <th scope="col" class="!px-5">{{ __('m09m10.roles.cols.role') }}</th>
                                <th scope="col">{{ __('m09m10.roles.cols.active_members') }}</th>
                                <th scope="col">{{ __('m09m10.roles.cols.usual_scope') }}</th>
                                <th scope="col">{{ __('m09m10.roles.cols.status') }}</th>
                                <th scope="col"><span class="sr-only">{{ __('m09m10.common.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($roles as $role)
                                @php $protected = $isProtected($role); @endphp
                                <tr>
                                    <td class="!px-5 !py-3.5 font-semibold text-ink">{{ $role->name }}</td>
                                    <td class="font-display bidi-ltr text-right">{{ $holderCounts[$role->id] ?? 0 }}</td>
                                    <td class="text-xs max-w-[260px]">{{ $role->description ?: __('m09m10.roles.no_description') }}</td>
                                    <td><span class="sf-badge {{ $protected ? 'badge-gray' : 'badge-teal' }}">{{ $protected ? __('m09m10.roles.protected') : __('m09m10.roles.editable') }}</span></td>
                                    <td class="whitespace-nowrap">
                                        <div class="flex items-center gap-1.5 justify-end">
                                            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch('open-modal', 'm09-perms-{{ $role->id }}')">{{ __('m09m10.roles.permissions') }}</button>
                                            <a href="{{ route('team.index', ['tab' => 'roles', 'impact' => $role->id]) }}#impact" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m09m10.roles.impact') }}</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <x-m09m10.side-card :title="__('m09m10.roles.matrix_title')">
            @foreach (__('m09m10.roles.matrix') as [$action, $condition])
                <div class="flex flex-wrap items-baseline justify-between gap-3 py-2.5 border-b border-[#EEEBE4] text-[13px]">
                    <span class="font-semibold">{{ $action }}</span>
                    <span class="text-xs text-muted">{{ $condition }}</span>
                </div>
            @endforeach
        </x-m09m10.side-card>
    </div>

    <aside class="w-full xl:w-[340px] shrink-0 flex flex-col gap-4" aria-label="{{ __('m09m10.common.rules') }}">
        <x-m09m10.side-card :title="__('m09m10.roles.side.before_title')">
            <x-m09m10.kv :k="__('m09m10.roles.side.affected')">{{ __('m09m10.roles.side.affected_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.roles.side.diff')">{{ __('m09m10.roles.side.diff_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.roles.side.save')">{{ __('m09m10.roles.side.save_v') }}</x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.roles.side.before_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.roles.side.protection_title')">
            <x-m09m10.note>{{ __('m09m10.roles.side.protection_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.roles.side.delegation_title')">
            <x-m09m10.note>{{ __('m09m10.roles.side.delegation_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
    </aside>
</div>

{{-- ============ إنشاء دور ============ --}}
@if ($can['roles'])
    <x-m09m10.dialog name="m09-role-add" maxWidth="lg" :show="$errors->has('role_form') && old('_form') === 'role-add'">
        <form method="POST" action="{{ route('team.roles.store') }}" class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="_form" value="role-add">
            <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.roles.add_title') }}</h2>
            <x-form-field name="name" :label="__('m09m10.roles.field_name')" required maxlength="120" autocomplete="off" />
            <x-form-field name="key" :label="__('m09m10.roles.field_key')" placeholder="custom-role" maxlength="40" class="bidi-ltr" autocomplete="off" />
            <x-form-field name="description" type="textarea" :label="__('m09m10.roles.field_description')" maxlength="1000" />
            <div class="flex justify-end gap-2">
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.save') }}</button>
            </div>
        </form>
    </x-m09m10.dialog>
@endif

{{-- ============ محرر الصلاحيات (مراجعة الأثر قبل الحفظ) ============ --}}
@foreach ($roles as $role)
    @php
        $protected = $isProtected($role);
        $roleKeys = $role->key === 'super-admin' ? $catalogKeys->keys()->all() : $role->permissions->pluck('key')->all();
        $editable = ! $protected && $can['roles'];
    @endphp
    <x-m09m10.dialog name="m09-perms-{{ $role->id }}" maxWidth="2xl">
        <form method="POST" action="{{ route('team.roles.permissions', $role) }}" class="p-6 space-y-4"
              x-data="m09RoleEditor(@js($roleKeys), @js(route('team.roles.impact', $role)), @js($editable))">
            @csrf
            <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.roles.editor.title', ['name' => $role->name]) }}</h2>
            @unless ($editable)
                <p class="rounded-lg bg-[#FAF8F4] px-3 py-2 text-xs text-muted">{{ $protected ? __('m09m10.roles.protected_reason') : \App\Support\M09M10\Access::reason('roles') }}</p>
            @endunless
            <div class="relative max-h-[46vh] overflow-auto rounded-xl border border-line">
                <table class="sf-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('m09m10.audit.filters.module') }}</th>
                            @foreach ($levels as $level)
                                <th scope="col" class="text-center">{{ __('m09m10.roles.editor.level_names.'.$level) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($modules as $code => $module)
                            <tr>
                                <th scope="row" class="text-right font-normal text-[13px] px-3"><span class="sf-badge badge-gray bidi-ltr">{{ $code }}</span> {{ __('messages.module.'.$code) }}</th>
                                @foreach ($levels as $level)
                                    @php $k = \App\Services\PermissionScopeService::permissionKey($code, $level); @endphp
                                    <td class="text-center">
                                        @if ($catalogKeys->has($k))
                                            <input type="checkbox" name="permissions[{{ $k }}]" value="1" aria-label="{{ $catalogKeys[$k]->name }}"
                                                   class="rounded border-[#B8B2A6]" :disabled="! editable" @checked(in_array($k, $roleKeys, true))
                                                   @change="toggle(@js($k), $event.target.checked)">
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <fieldset>
                <legend class="sf-label">{{ __('m09m10.roles.editor.extra') }}</legend>
                <div class="mt-1 flex flex-wrap gap-x-4 gap-y-2">
                    @foreach ($extraKeys as $k)
                        @if ($catalogKeys->has($k))
                            <label class="flex items-center gap-2 text-xs">
                                <input type="checkbox" name="permissions[{{ $k }}]" value="1" class="rounded border-[#B8B2A6]" :disabled="! editable" @checked(in_array($k, $roleKeys, true)) @change="toggle(@js($k), $event.target.checked)">
                                {{ $catalogKeys[$k]->name }} <span class="text-muted bidi-ltr">{{ $k }}</span>
                            </label>
                        @endif
                    @endforeach
                </div>
            </fieldset>

            <section class="rounded-xl bg-[#FAF8F4] px-4 py-3 text-[13px]" aria-live="polite">
                <h3 class="text-xs font-semibold text-muted">{{ __('m09m10.roles.editor.review') }}</h3>
                <p class="mt-1" x-show="! added.length && ! removed.length">{{ __('m09m10.roles.editor.none') }}</p>
                <p class="mt-1 text-green-700" x-show="added.length"><span class="font-semibold">{{ __('m09m10.roles.editor.added') }}:</span> <span class="bidi-ltr" x-text="added.join('، ')"></span></p>
                <p class="mt-1 text-red-700" x-show="removed.length"><span class="font-semibold">{{ __('m09m10.roles.editor.removed') }}:</span> <span class="bidi-ltr" x-text="removed.join('، ')"></span></p>
                <p class="mt-1 text-muted" x-show="affected !== null" x-text="affectedText"></p>
            </section>

            <div class="flex flex-wrap justify-between gap-2">
                @if ($editable)
                    <div class="flex gap-2">
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" x-data @click="$dispatch('open-modal', 'm09-role-edit-{{ $role->id }}')">{{ __('m09m10.roles.edit') }}</button>
                        <button type="submit" form="m09-role-del-{{ $role->id }}" class="sf-btn sf-btn-ghost sf-btn-sm text-red-700">{{ __('m09m10.roles.delete') }}</button>
                    </div>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
                    @if ($editable)
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m09m10.roles.editor.save') }}</button>
                    @endif
                </div>
            </div>
        </form>
        @if ($editable)
            <form id="m09-role-del-{{ $role->id }}" method="POST" action="{{ route('team.roles.destroy', $role) }}" class="hidden" onsubmit="return confirm(@js(__('m09m10.roles.delete').'؟'))">@csrf @method('DELETE')</form>
        @endif
    </x-m09m10.dialog>

    @if ($editable)
        <x-m09m10.dialog name="m09-role-edit-{{ $role->id }}" maxWidth="lg">
            <form method="POST" action="{{ route('team.roles.update', $role) }}" class="p-6 space-y-4">
                @csrf @method('PATCH')
                <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.roles.edit') }} · {{ $role->name }}</h2>
                <x-form-field name="name" :label="__('m09m10.roles.field_name')" :value="$role->name" required maxlength="120" />
                <x-form-field name="description" type="textarea" :label="__('m09m10.roles.field_description')" :value="$role->description" maxlength="1000" />
                <div class="flex justify-end gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.save') }}</button>
                </div>
            </form>
        </x-m09m10.dialog>
    @endif
@endforeach

@once
    @push('scripts')
        <script>
            // مراجعة الأثر: الفرق المحلي فوري، وعدد المتأثرين من الخادم (POST team.roles.impact — قراءة صرفة).
            function m09RoleEditor(initial, impactUrl, editable) {
                return {
                    initial: [...initial], current: new Set(initial), added: [], removed: [], affected: null, affectedText: '', editable, timer: null,
                    toggle(key, on) {
                        on ? this.current.add(key) : this.current.delete(key);
                        this.added = [...this.current].filter(k => ! this.initial.includes(k)).sort();
                        this.removed = this.initial.filter(k => ! this.current.has(k)).sort();
                        clearTimeout(this.timer);
                        this.timer = setTimeout(() => this.fetchImpact(), 250);
                    },
                    async fetchImpact() {
                        try {
                            const res = await fetch(impactUrl, {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                body: JSON.stringify({ permissions: [...this.current] }),
                            });
                            if (! res.ok) return;
                            const data = await res.json();
                            this.affected = data.affected_count;
                            this.affectedText = @js(__('m09m10.roles.editor.affected', ['n' => '__N__'])).replace('__N__', data.affected_count) + (data.affected.length ? ' — ' + data.affected.map(a => a.name).join('، ') : '');
                        } catch (e) { /* المراجعة المحلية تبقى ظاهرة */ }
                    },
                };
            }
        </script>
    @endpush
@endonce
