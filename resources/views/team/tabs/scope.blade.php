<x-card :title="__('messages.team.tabs.scope')">
    <div class="mb-4">
        <p class="text-xs text-muted">{{ __('messages.team.scope_hint') }}</p>
    </div>

    <div class="rounded-xl border border-[#E3DFD6] p-4 @if ($errors->has('scope_form')) border-red-200 @endif">
        @if ($errors->has('scope_form'))
            <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('scope_form') }}</div>
        @endif
        <form method="POST" action="{{ route('team.scopes.store') }}" class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-end" x-data="{ all: true }">
            @csrf
            <div>
                <x-input-label>{{ __('messages.team.col_agent') }} <span class="text-red-500">*</span></x-input-label>
                <select name="user_id" class="sf-input w-full" required>
                    <option value="">{{ __('messages.team.col_action') }}…</option>
                    @foreach ($members->where('is_active', true) as $member)
                        <option value="{{ $member->id }}" @selected(old('user_id') == $member->id)>{{ $member->name }} · {{ $member->email }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label>{{ __('messages.team.col_role') }} <span class="text-red-500">*</span></x-input-label>
                <select name="role_id" class="sf-input w-full" required>
                    <option value="">{{ __('messages.team.col_action') }}…</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected(old('role_id') == $role->id)>{{ $role->name }} {{ $isProtected($role) ? '· ' . __('messages.team.system_role') : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label>{{ __('messages.team.col_scope') }}</x-input-label>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-2 text-sm text-ink cursor-pointer">
                        <input type="checkbox" name="branches[_all]" value="1" x-model="all" class="rounded border-[#B8B2A6]" />
                        {{ __('messages.team.all_branches') }}
                    </label>
                </div>
            </div>
            <div class="lg:col-span-3">
                <x-input-label>{{ __('messages.team.selected_branches') }}</x-input-label>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($branches as $branch)
                        <label class="flex items-center gap-2 text-xs text-ink cursor-pointer rounded-lg border border-[#E3DFD6] px-3 py-2" :class="all && 'opacity-50'">
                            <input type="checkbox" name="branches[{{ $branch->id }}]" value="{{ $branch->id }}" :disabled="all" class="rounded border-[#B8B2A6]" />
                            {{ $branch->name }}
                            <span class="text-muted bidi-ltr">({{ $branch->code }})</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="lg:col-span-3 flex justify-end">
                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                    <x-icon name="plus" class="w-4 h-4" />
                    {{ __('messages.team.role_assign_new') }}
                </button>
            </div>
        </form>
    </div>

    @if ($assignments->isEmpty())
        <div class="mt-4">
            <x-state-empty icon="grid" :hint="__('messages.team.no_scopes')" />
        </div>
    @else
        <div class="overflow-x-auto mt-4">
            <table class="sf-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-right">{{ __('messages.team.col_agent') }}</th>
                        <th class="text-right">{{ __('messages.team.col_role') }}</th>
                        <th class="text-right hidden md:table-cell">{{ __('messages.team.col_scope') }}</th>
                        <th class="text-right">{{ __('messages.team.col_action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($assignments as $assignment)
                        <tr>
                            <td>
                                <div class="font-semibold text-ink">{{ $assignment->user?->name ?? '—' }}</div>
                                <div class="text-[11px] text-muted bidi-ltr">{{ $assignment->user?->email ?? '—' }} @if (! $assignment->user?->is_active) <span class="sf-badge badge-gray">{{ __('messages.common.inactive') }}</span> @endif</div>
                            </td>
                            <td>
                                <span class="sf-badge badge-blue">{{ $assignment->role?->name ?? '—' }}</span>
                                @if ($assignment->role?->is_system)
                                    <span class="sf-badge badge-gray">{{ __('messages.team.system_role') }}</span>
                                @endif
                            </td>
                            <td class="hidden md:table-cell">
                                @if ($assignment->coversAllBranches())
                                    <span class="sf-badge badge-green">{{ __('messages.team.all_branches') }}</span>
                                @else
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($branches->whereIn('id', $assignment->branch_scope ?? []) as $branch)
                                            <span class="sf-badge badge-teal">{{ $branch->name }}</span>
                                        @endforeach
                                        @if ($branches->whereIn('id', $assignment->branch_scope ?? [])->isEmpty())
                                            <span class="text-xs text-muted">—</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center gap-1">
                                    <button type="button" x-data @click="$dispatch('sf-open-team-scope-edit-{{ $assignment->id }}')" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.team.member_edit') }}">
                                        <x-icon name="edit" class="w-4 h-4" />
                                    </button>
                                    <form method="POST" action="{{ route('team.scopes.destroy', $assignment) }}" onsubmit="return confirm('{{ __('messages.team.scope_removed_toast') }}؟')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.team.actions_revoke') }}">
                                            <x-icon name="x" class="w-4 h-4" />
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-card>

@foreach ($assignments as $assignment)
    <x-modal name="sf-team-scope-edit-{{ $assignment->id }}" maxWidth="xl" x-data>
        <form method="POST" action="{{ route('team.scopes.update', $assignment) }}" class="p-6 space-y-4" x-data="{ all: {{ $assignment->coversAllBranches() ? 'true' : 'false' }} }">
            @csrf
            @method('PATCH')
            <div class="text-lg font-bold font-display text-ink">{{ __('messages.team.scope_updated_toast') }} · {{ $assignment->user?->name ?? '—' }}</div>
            <div>
                <x-input-label>{{ __('messages.team.col_role') }} <span class="text-red-500">*</span></x-input-label>
                <select name="role_id" class="sf-input w-full" required>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected($assignment->role_id === $role->id)>{{ $role->name }} {{ $isProtected($role) ? '· ' . __('messages.team.system_role') : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label>{{ __('messages.team.col_scope') }}</x-input-label>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-2 text-sm text-ink cursor-pointer">
                        <input type="checkbox" name="branches[_all]" value="1" x-model="all" class="rounded border-[#B8B2A6]" />
                        {{ __('messages.team.all_branches') }}
                    </label>
                </div>
            </div>
            <div>
                <x-input-label>{{ __('messages.team.selected_branches') }}</x-input-label>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($branches as $branch)
                        <label class="flex items-center gap-2 text-xs text-ink cursor-pointer rounded-lg border border-[#E3DFD6] px-3 py-2" :class="all && 'opacity-50'">
                            <input type="checkbox" name="branches[{{ $branch->id }}]" value="{{ $branch->id }}" :disabled="all"
                                @checked(in_array((string) $branch->id, $assignment->branch_scope ?? [], true)) class="rounded border-[#B8B2A6]" />
                            {{ $branch->name }}
                            <span class="text-muted bidi-ltr">({{ $branch->code }})</span>
                        </label>
                    @endforeach
                </div>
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