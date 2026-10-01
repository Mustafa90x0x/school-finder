<x-card :title="__('messages.team.tabs.roles')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-muted">{{ __('messages.team.system_role_hint') }}</p>
        <button type="button" x-data @click="$dispatch('sf-open-team-role-add')" class="sf-btn sf-btn-primary sf-btn-sm">
            <x-icon name="plus" class="w-4 h-4" />
            {{ __('messages.team.role_new') }}
        </button>
    </div>

    @if ($errors->has('role_form'))
        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('role_form') }}</div>
    @endif

    @if ($roles->filter(fn ($r) => ! $r->is_system)->isEmpty())
        <x-state-empty icon="shield" :hint="__('messages.team.no_roles')" />
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach ($roles as $role)
                @php $roleKeys = $role->permissions->pluck('key')->all(); @endphp
                <div class="rounded-xl border border-[#E3DFD6] p-4 space-y-3 @if ($role->is_system) opacity-80 bg-[#F6F4EE] @endif">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold font-display text-ink flex items-center gap-2">
                                {{ $role->name }}
                                @if ($isProtected($role))
                                    <span class="sf-badge badge-gray">{{ __('messages.team.system_role') }}</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-muted bidi-ltr mt-0.5">{{ $role->key }}</div>
                        </div>
                        <span class="sf-badge badge-blue">{{ __('messages.team.col_permissions') }} {{ Number::format($role->permissions_count) }}</span>
                    </div>

                    <p class="text-xs text-muted min-h-[1.25rem]">{{ $role->description ?? '—' }}</p>

                    <div class="flex items-center justify-between text-[11px] text-muted">
                        <span>{{ __('messages.team.col_users') }} {{ Number::format($role->assignments_count) }}</span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        @unless ($isProtected($role))
                            <button type="button" x-data @click="$dispatch('sf-open-team-role-edit-{{ $role->id }}')" class="sf-btn sf-btn-secondary sf-btn-sm">
                                <x-icon name="edit" class="w-4 h-4" />
                                {{ __('messages.team.member_edit') }}
                            </button>
                            <button type="button" x-data @click="$dispatch('sf-open-team-role-perms-{{ $role->id }}')" class="sf-btn sf-btn-secondary sf-btn-sm">
                                <x-icon name="shield" class="w-4 h-4" />
                                {{ __('messages.team.col_permissions') }}
                            </button>
                            <form method="POST" action="{{ route('team.roles.destroy', $role) }}" onsubmit="return confirm('{{ __('messages.team.role_deleted_toast') }}؟')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="sf-btn sf-btn-danger sf-btn-sm">
                                    <x-icon name="x" class="w-4 h-4" />
                                    {{ __('messages.team.role_deleted_toast') }}
                                </button>
                            </form>
                        @else
                            <span class="text-[11px] text-muted">{{ __('messages.team.system_role') }} · {{ Number::format($role->permissions_count) }} {{ __('messages.team.col_permissions') }}</span>
                        @endunless
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</x-card>

{{-- دور جديد --}}
<x-modal name="sf-team-role-add" maxWidth="lg">
    <form method="POST" action="{{ route('team.roles.store') }}" class="p-6 space-y-4">
        @csrf
        <div class="text-lg font-bold font-display text-ink">{{ __('messages.team.role_new') }}</div>
        <div>
            <x-input-label>{{ __('messages.team.field_role_name') }} <span class="text-red-500">*</span></x-input-label>
            <x-text-input name="name" class="w-full" value="{{ old('name') }}" required autocomplete="off" />
        </div>
        <div>
            <x-input-label>{{ __('messages.team.field_role_key') }}</x-input-label>
            <x-text-input name="key" class="w-full bidi-ltr" value="{{ old('key') }}" placeholder="custom-role" autocomplete="off" />
        </div>
        <div>
            <x-input-label>{{ __('messages.team.field_description') }}</x-input-label>
            <textarea name="description" rows="3" class="sf-input w-full">{{ old('description') }}</textarea>
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="show = false">{{ __('messages.common.cancel') }}</button>
            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                <x-icon name="check" class="w-4 h-4" />
                {{ __('messages.common.save') }}
            </button>
        </div>
    </form>
</x-modal>

@foreach ($roles as $role)
    <x-modal name="sf-team-role-edit-{{ $role->id }}" maxWidth="lg">
        <form method="POST" action="{{ route('team.roles.update', $role) }}" class="p-6 space-y-4">
            @csrf
            @method('PATCH')
            <div class="text-lg font-bold font-display text-ink">{{ __('messages.team.member_edit') }} · {{ $role->name }}</div>
            <div>
                <x-input-label>{{ __('messages.team.field_role_name') }} <span class="text-red-500">*</span></x-input-label>
                <x-text-input name="name" class="w-full" value="{{ old('name', $role->name) }}" required autocomplete="off" />
            </div>
            <div>
                <x-input-label>{{ __('messages.team.field_description') }}</x-input-label>
                <textarea name="description" rows="3" class="sf-input w-full">{{ old('description', $role->description) }}</textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="show = false">{{ __('messages.common.cancel') }}</button>
                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                    <x-icon name="check" class="w-4 h-4" />
                    {{ __('messages.common.save') }}
                </button>
            </div>
        </form>
    </x-modal>

    <x-modal name="sf-team-role-perms-{{ $role->id }}" maxWidth="2xl">
        <form method="POST" action="{{ route('team.roles.permissions', $role) }}" class="p-6 space-y-4">
            @csrf
            <div class="text-lg font-bold font-display text-ink">{{ __('messages.team.col_permissions') }} · {{ $role->name }}</div>
            <div class="space-y-4 max-h-[50vh] overflow-y-auto">
                @foreach ($permissionCatalog as $code => $permissions)
                    <div>
                        <div class="font-semibold text-ink text-sm flex items-center gap-2">
                            <span class="sf-badge badge-gray">{{ $code }}</span>
                            {{ __('messages.team.module_names.' . $code) }}
                        </div>
                        <div class="mt-2 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                            @foreach ($permissions as $permission)
                                <label class="flex items-center gap-2 text-xs text-ink cursor-pointer rounded-lg border border-[#E3DFD6] px-3 py-2">
                                    <input type="checkbox" name="permissions[{{ $permission->key }}]" value="1"
                                        @checked(in_array($permission->key, $roleKeys, true)) class="rounded border-[#B8B2A6]" />
                                    <span>{{ $permission->name }}</span>
                                    <span class="ms-auto sf-badge @if ($permission->level === 'screen') badge-blue @else badge-gray @endif">{{ __('messages.team.level_' . $permission->level) }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="show = false">{{ __('messages.common.cancel') }}</button>
                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                    <x-icon name="check" class="w-4 h-4" />
                    {{ __('messages.common.save') }}
                </button>
            </div>
        </form>
    </x-modal>
@endforeach