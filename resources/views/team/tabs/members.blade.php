<x-card :title="__('messages.team.tabs.members')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('team.index') }}" class="flex items-center gap-2" x-data="{ dirty: false }">
            <input type="hidden" name="tab" value="members">
            <x-text-input name="q" class="w-56" :value="$search" placeholder="{{ __('messages.team.audit_search') }}" @input="dirty = true" />
            <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm" :disabled="! dirty">
                <x-icon name="search" class="w-4 h-4" />
                {{ __('messages.common.search') }}
            </button>
        </form>
        <button type="button" x-data @click="$dispatch('sf-open-team-member-add')" class="sf-btn sf-btn-primary sf-btn-sm">
            <x-icon name="plus" class="w-4 h-4" />
            {{ __('messages.team.member_new') }}
        </button>
    </div>

    @if ($errors->has('member_form'))
        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('member_form') }}</div>
    @endif

    @if ($members->isEmpty())
        <x-state-empty icon="user-circle" :hint="__('messages.team.no_members')" />
    @else
        <div class="overflow-x-auto">
            <table class="sf-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-right">{{ __('messages.team.col_agent') }}</th>
                        <th class="text-right hidden md:table-cell">{{ __('messages.team.col_email') }}</th>
                        <th class="text-right hidden lg:table-cell">{{ __('messages.team.col_access') }}</th>
                        <th class="text-right">{{ __('messages.team.col_status') }}</th>
                        <th class="text-right">{{ __('messages.team.col_action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <td>
                                <div class="font-semibold text-ink">{{ $member->name }}</div>
                                <div class="text-[11px] text-muted">{{ $member->roleAssignments->flatMap(fn ($a) => [$a->role?->name])->filter()->implode('، ') ?: '—' }}</div>
                            </td>
                            <td class="hidden md:table-cell text-xs bidi-ltr">{{ $member->email }}</td>
                            <td class="hidden lg:table-cell">
                                <div class="flex flex-wrap gap-1">
                                    @forelse ($member->roleAssignments as $assignment)
                                        @php $role = $assignment->role; @endphp
                                        @if ($role)
                                            <span class="sf-badge badge-blue">{{ $role->name }}</span>
                                        @endif
                                    @empty
                                        <span class="text-xs text-muted">—</span>
                                    @endforelse
                                </div>
                            </td>
                            <td>
                                <span @class(['sf-badge', 'badge-green' => $member->is_active, 'badge-gray' => ! $member->is_active])>
                                    {{ $member->is_active ? __('messages.common.active') : __('messages.common.inactive') }}
                                </span>
                            </td>
                            <td>
                                <div class="flex items-center gap-1">
                                    @unless ($member->is(auth()->user()))
                                        <form method="POST" action="{{ route('team.members.toggle', $member) }}">
                                            @csrf
                                            <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ $member->is_active ? __('messages.team.member_deactivated_toast') : __('messages.team.member_activated_toast') }}">
                                                <x-icon name="{{ $member->is_active ? 'x' : 'check' }}" class="w-4 h-4" />
                                            </button>
                                        </form>
                                    @endunless
                                    <button type="button" x-data @click="$dispatch('sf-open-team-member-edit-{{ $member->id }}')" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.team.member_edit') }}">
                                        <x-icon name="edit" class="w-4 h-4" />
                                    </button>
                                    <button type="button" x-data @click="$dispatch('sf-open-team-member-pass-{{ $member->id }}')" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.team.member_password') }}">
                                        <x-icon name="lock" class="w-4 h-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-card>

{{-- إضافة عضو --}}
<x-modal name="sf-team-member-add" maxWidth="lg">
    <form method="POST" action="{{ route('team.members.store') }}" class="p-6 space-y-4">
        @csrf
        <div class="text-lg font-bold font-display text-ink">{{ __('messages.team.member_new') }}</div>
        <div>
            <x-input-label>{{ __('messages.team.field_name') }} <span class="text-red-500">*</span></x-input-label>
            <x-text-input name="name" class="w-full" value="{{ old('name') }}" required autocomplete="off" />
        </div>
        <div>
            <x-input-label>{{ __('messages.team.field_email') }} <span class="text-red-500">*</span></x-input-label>
            <x-text-input name="email" type="email" class="w-full" value="{{ old('email') }}" required autocomplete="off" />
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <x-input-label>{{ __('messages.team.field_password') }}</x-input-label>
                <x-text-input name="password" type="password" class="w-full" autocomplete="new-password" />
            </div>
            <div>
                <x-input-label>{{ __('messages.team.field_locale') }}</x-input-label>
                <select name="locale" class="sf-input w-full">
                    <option value="ar" @selected(old('locale', 'ar') === 'ar')>{{ __('messages.common.ar') }}</option>
                    <option value="en" @selected(old('locale') === 'en')>{{ __('messages.common.en') }}</option>
                </select>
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

@foreach ($members as $member)
    <x-modal name="sf-team-member-edit-{{ $member->id }}" maxWidth="lg">
        <form method="POST" action="{{ route('team.members.update', $member) }}" class="p-6 space-y-4">
            @csrf
            @method('PATCH')
            <div class="text-lg font-bold font-display text-ink">{{ __('messages.team.member_edit') }} · {{ $member->name }}</div>
            <div>
                <x-input-label>{{ __('messages.team.field_name') }} <span class="text-red-500">*</span></x-input-label>
                <x-text-input name="name" class="w-full" value="{{ old('name', $member->name) }}" required autocomplete="off" />
            </div>
            <div>
                <x-input-label>{{ __('messages.team.field_locale') }}</x-input-label>
                <select name="locale" class="sf-input w-full">
                    <option value="ar" @selected(old('locale', $member->locale) === 'ar')>{{ __('messages.common.ar') }}</option>
                    <option value="en" @selected(old('locale', $member->locale) === 'en')>{{ __('messages.common.en') }}</option>
                </select>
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

    <x-modal name="sf-team-member-pass-{{ $member->id }}" maxWidth="md">
        <form method="POST" action="{{ route('team.members.password', $member) }}" class="p-6 space-y-4">
            @csrf
            <div class="text-lg font-bold font-display text-ink">{{ __('messages.team.member_password') }} · {{ $member->name }}</div>
            <div>
                <x-input-label>{{ __('messages.team.field_password') }} <span class="text-red-500">*</span></x-input-label>
                <x-text-input name="password" type="password" class="w-full" required minlength="8" autocomplete="new-password" />
            </div>
            <div>
                <x-input-label>{{ __('messages.team.field_password_confirm') }} <span class="text-red-500">*</span></x-input-label>
                <x-text-input name="password_confirmation" type="password" class="w-full" required minlength="8" autocomplete="new-password" />
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="show = false">{{ __('messages.common.cancel') }}</button>
                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                    <x-icon name="lock" class="w-4 h-4" />
                    {{ __('messages.common.save') }}
                </button>
            </div>
        </form>
    </x-modal>
@endforeach