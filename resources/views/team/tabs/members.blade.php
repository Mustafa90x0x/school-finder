{{--
    M09 S01 أعضاء الفريق (ص 53). الأعضاء والدعوات المعلقة في قائمة واحدة، بمرشّحات حقيقية (GET).
    حالات العضوية: دعوة معلقة · نشط · معلق · ملغى. «آخر نشاط» = آخر دخول أو آخر إجراء مسجَّل.
--}}
@php
    $branchNames = $branches->pluck('name', 'id');
    $scopeText = fn ($scopes) => $scopes->map(fn ($s) => $s === null ? __('m09m10.common.all_branches') : collect($s)->map(fn ($id) => $branchNames[$id] ?? '#'.$id)->implode(' · '))->unique()->implode(' | ') ?: '—';
    $statusColor = ['active' => 'green', 'invited' => 'blue', 'suspended' => 'amber', 'revoked' => 'gray'];
    $when = function ($at) {
        if ($at === null) return null;
        if ($at->isToday()) return __('m09m10.common.today_at', ['time' => $at->format('H:i')]);
        if ($at->isYesterday()) return __('m09m10.common.yesterday_at', ['time' => $at->format('H:i')]);
        return $at->translatedFormat('j F');
    };
    $base = ['tab' => 'members'] + array_filter(['branch' => $filters['branch'] ?? null, 'role' => $filters['role'] ?? null]);
    $chips = ['all' => 'all', 'active' => 'active', 'invited' => 'invited', 'inactive' => 'inactive'];
    $currentStatus = $filters['status'] ?? 'all';
    $assignableRoles = $roles;
    $inviteLink = session('sf_invite_link_once');
@endphp

{{-- المرشّحات: شرائح الحالة + حبتا «الفرع» و«الدور» بسهم (روابط GET). --}}
@php
    $memberFilterUrl = fn ($k, $v) => route('team.index', array_filter(
        ['tab' => 'members', 'status' => $currentStatus === 'all' ? null : $currentStatus] + array_merge($base, [$k => $v]),
        fn ($x) => $x !== null && $x !== ''));
@endphp
<div class="flex flex-wrap items-center gap-2 pt-4 pb-3">
    @foreach ($chips as $key => $countKey)
        <a href="{{ route('team.index', $base + ($key === 'all' ? [] : ['status' => $key])) }}"
           @class(['sf-chip', 'sf-chip-active' => $currentStatus === $key])
           aria-pressed="{{ $currentStatus === $key ? 'true' : 'false' }}">
            {{ __('m09m10.members.chips.'.$key) }} <span class="sf-chip-count bidi-ltr">{{ $counts[$countKey] }}</span>
        </a>
    @endforeach
    <x-m09m10.filter-pill key="branch" :label="__('m09m10.members.filter_branch')" :options="$branches->pluck('name', 'id')->all()" :current="$filters['branch'] ?? null" :url="$memberFilterUrl" />
    <x-m09m10.filter-pill key="role" :label="__('m09m10.members.filter_role')" :options="$roles->pluck('name', 'id')->all()" :current="$filters['role'] ?? null" :url="$memberFilterUrl" />
    @if ($filtered)
        <a href="{{ route('team.index', ['tab' => 'members']) }}" class="text-xs font-semibold text-primary-700 underline-offset-2 hover:underline">{{ __('m09m10.common.clear_filters') }}</a>
    @endif
</div>

@if ($inviteLink)
    <div class="mb-4 rounded-[14px] border border-blue-100 bg-blue-100/60 px-4 py-3 text-[13px] text-blue-700" role="status" x-data="{ copied: false }">
        <div class="font-semibold">{{ __('m09m10.invitations.link_once_title', ['email' => $inviteLink['email']]) }}</div>
        <div class="mt-1 text-xs">{{ __('m09m10.invitations.link_once_hint') }}</div>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            <input type="text" readonly value="{{ $inviteLink['url'] }}" class="sf-input bidi-ltr flex-1 min-w-[16rem] text-xs" aria-label="{{ __('m09m10.invitations.link_label') }}" x-ref="link" @focus="$el.select()">
            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="navigator.clipboard?.writeText($refs.link.value); copied = true">
                <span x-show="! copied">{{ __('m09m10.common.copy') }}</span><span x-show="copied" x-cloak>{{ __('m09m10.common.copied') }}</span>
            </button>
        </div>
    </div>
@endif

@foreach (['member_form', 'invite_form'] as $bag)
    @if ($errors->has($bag))
        <div class="mb-4 rounded-xl border border-red-100 bg-red-100 px-4 py-2.5 text-sm text-red-700" role="alert">{{ $errors->first($bag) }}</div>
    @endif
@endforeach

<div class="flex flex-col xl:flex-row gap-5 items-start pt-2">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="sf-card overflow-hidden" aria-labelledby="m09-members-h">
            <h2 id="m09-members-h" class="sr-only">{{ __('messages.team.tabs.members') }}</h2>
            <x-m09m10.strip>{{ __('m09m10.members.strip') }}</x-m09m10.strip>

            @if ($counts['all'] === 0)
                <x-state-empty icon="users" :title="__('m09m10.members.empty_title')" :hint="__('m09m10.members.empty_hint')">
                    @if ($can['members'])
                        <x-slot name="actions"><button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('open-modal', 'm09-invite')">{{ __('m09m10.members.invite') }}</button></x-slot>
                    @endif
                </x-state-empty>
            @elseif ($rows->isEmpty())
                <x-state-filtered-empty :title="__('m09m10.common.no_results_title')" :hint="__('m09m10.members.no_results_hint')">
                    <x-slot name="actions"><a href="{{ route('team.index', ['tab' => 'members']) }}" class="sf-btn sf-btn-secondary">{{ __('m09m10.common.clear_filters') }}</a></x-slot>
                </x-state-filtered-empty>
            @else
                <div class="relative overflow-x-auto">
                    <table class="sf-table">
                        <thead>
                            <tr>
                                <th scope="col" class="!px-5">{{ __('m09m10.members.cols.member') }}</th>
                                <th scope="col">{{ __('m09m10.members.cols.role') }}</th>
                                <th scope="col">{{ __('m09m10.members.cols.scope') }}</th>
                                <th scope="col">{{ __('m09m10.members.cols.status') }}</th>
                                <th scope="col">{{ __('m09m10.members.cols.last_activity') }}</th>
                                <th scope="col"><span class="sr-only">{{ __('m09m10.common.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td class="!px-5 !py-3.5">
                                        @if ($row->type === 'member')
                                            <a href="{{ route('team.index', ['tab' => 'scope']) }}#assignments" class="font-semibold text-ink hover:underline underline-offset-2">{{ $row->name }}</a>
                                        @else
                                            <span class="font-semibold text-ink">{{ $row->name }}</span>
                                        @endif
                                        <div class="text-[11px] text-muted bidi-ltr text-right">{{ $row->email }}</div>
                                    </td>
                                    <td>{{ $row->roles->pluck('name')->implode('، ') ?: '—' }}</td>
                                    <td>{{ $scopeText($row->scopes) }}</td>
                                    <td><span class="sf-badge badge-{{ $statusColor[$row->status] }}">{{ __('m09m10.members.statuses.'.$row->status) }}</span></td>
                                    <td class="text-muted whitespace-nowrap">
                                        @if ($row->type === 'invitation')
                                            {{ __('m09m10.members.never_signed_in') }}
                                        @else
                                            {{ $when($row->last_activity_at) ?? __('m09m10.members.no_activity') }}
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <div class="flex items-center gap-1.5 justify-end">
                                            @if (! $can['members'])
                                                <x-action-button variant="secondary" size="sm" :disabled="true" :reason="\App\Support\M09M10\Access::reason('members')" reason-display="hidden">{{ __('m09m10.common.edit') }}</x-action-button>
                                            @elseif ($row->type === 'invitation')
                                                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch('open-modal', 'm09-inv-{{ $row->id }}')">{{ __('m09m10.common.edit') }}</button>
                                                <form method="POST" action="{{ route('team.invitations.resend', $row->id) }}">@csrf<button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m09m10.members.actions.resend') }}</button></form>
                                            @else
                                                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch('open-modal', 'm09-mem-{{ $row->id }}')">{{ __('m09m10.common.edit') }}</button>
                                                @if ($row->model->is(auth()->user()))
                                                    <x-action-button variant="secondary" size="sm" :disabled="true" :reason="__('messages.team.self_toggle_error')" reason-display="hidden">{{ __('m09m10.members.actions.suspend') }}</x-action-button>
                                                @elseif ($row->status === 'active')
                                                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch('open-modal', 'm09-suspend-{{ $row->id }}')">{{ __('m09m10.members.actions.suspend') }}</button>
                                                @else
                                                    <form method="POST" action="{{ route('team.members.status', [$row->id, 'reactivate']) }}">@csrf<button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m09m10.members.actions.reactivate') }}</button></form>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            {{-- أثر التعليق: لكل عضو غير نشط بقي له سجل — نشاطه التاريخي باقٍ، وعمله المفتوح يحتاج مسؤولاً. --}}
            @foreach ($inactiveWork as $item)
                @php $w = $item['work']; $m = $item['member']; @endphp
                <x-m09m10.strip tone="warn">
                    {{ __('m09m10.members.inactive_strip', ['name' => $m->name, 'status' => __('m09m10.members.statuses_verb.'.$m->membershipStatus()), 'history' => $w['history'], 'open' => $w['total']]) }}
                    @if ($w['total'] > 0)
                        <span class="block text-xs mt-0.5">{{ __('m09m10.members.open_breakdown', ['o' => $w['opportunities'], 't' => $w['tasks'], 'i' => $w['inquiries'], 'v' => $w['visits']]) }}</span>
                    @endif
                    <x-slot name="action">
                        @if ($w['total'] === 0)
                            <x-action-button variant="secondary" :disabled="true" :reason="__('m09m10.members.nothing_to_reassign')" reason-display="hidden">{{ __('m09m10.members.actions.reassign') }}</x-action-button>
                        @elseif (! $can['members'])
                            <x-action-button variant="secondary" :disabled="true" :reason="\App\Support\M09M10\Access::reason('members')" reason-display="hidden">{{ __('m09m10.members.actions.reassign') }}</x-action-button>
                        @else
                            <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('open-modal', 'm09-reassign-{{ $m->id }}')">{{ __('m09m10.members.actions.reassign') }}</button>
                        @endif
                    </x-slot>
                </x-m09m10.strip>
            @endforeach
        </section>
    </div>

    <aside class="w-full xl:w-[340px] shrink-0 flex flex-col gap-4" aria-label="{{ __('m09m10.common.rules') }}">
        <x-m09m10.side-card :title="__('m09m10.members.side.effect_title')">
            <x-m09m10.kv :k="__('m09m10.members.side.history')">{{ __('m09m10.members.side.history_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.members.side.open_items')">{{ __('m09m10.members.side.open_items_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.members.side.sessions')">{{ __('m09m10.members.side.sessions_v') }}</x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.members.side.effect_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.members.side.invites_title')">
            <x-m09m10.kv :k="__('m09m10.members.side.pending_invites')"><span class="bidi-ltr">{{ $counts['invited'] }}</span></x-m09m10.kv>
            @if ($invitationTtl)
                <x-m09m10.kv :k="__('m09m10.members.side.invite_validity')">{{ trans_choice('m09m10.members.side.hours', $invitationTtl, ['n' => $invitationTtl]) }}</x-m09m10.kv>
            @else
                <x-m09m10.kv :k="__('m09m10.members.side.invite_validity')" :muted="true">{{ __('m09m10.members.side.invite_validity_pending') }}</x-m09m10.kv>
            @endif
            <x-m09m10.note>{{ __('m09m10.members.side.invites_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.members.side.limits_title')">
            <x-m09m10.note>{{ __('m09m10.members.side.limits_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
    </aside>
</div>

{{-- ============ الحوارات ============ --}}
@include('team.tabs._invite_modal', ['assignableRoles' => $assignableRoles])

@foreach ($rows as $row)
    @if ($row->type === 'invitation')
        <x-m09m10.dialog name="m09-inv-{{ $row->id }}" maxWidth="lg">
            <form method="POST" action="{{ route('team.invitations.update', $row->id) }}" class="p-6 space-y-4">
                @csrf @method('PATCH')
                <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.invitations.edit_title', ['email' => $row->email]) }}</h2>
                <x-form-field name="name" :label="__('messages.team.field_name')" :value="$row->name" maxlength="120" />
                @include('team.tabs._role_scope_fields', ['prefix' => 'inv'.$row->id, 'roleId' => $row->model->role_id, 'scope' => $row->model->branch_scope])
                <div class="flex flex-wrap justify-between gap-2 pt-2">
                    <button type="submit" form="m09-inv-revoke-{{ $row->id }}" class="sf-btn sf-btn-ghost sf-btn-sm text-red-700">{{ __('m09m10.invitations.revoke') }}</button>
                    <div class="flex gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.save') }}</button>
                    </div>
                </div>
            </form>
            <form id="m09-inv-revoke-{{ $row->id }}" method="POST" action="{{ route('team.invitations.revoke', $row->id) }}" class="hidden">@csrf</form>
        </x-m09m10.dialog>
    @elseif ($can['members'])
        @php $member = $row->model; @endphp
        <x-m09m10.dialog name="m09-mem-{{ $row->id }}" maxWidth="lg">
            <div class="p-6 space-y-5">
                <form method="POST" action="{{ route('team.members.update', $member) }}" class="space-y-4">
                    @csrf @method('PATCH')
                    <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.members.edit_title', ['name' => $member->name]) }}</h2>
                    <x-form-field name="name" :label="__('messages.team.field_name')" :value="$member->name" required maxlength="120" />
                    <x-form-field name="locale" type="select" :label="__('messages.team.field_locale')" :value="$member->locale" :options="['ar' => __('messages.common.ar'), 'en' => __('messages.common.en')]" />
                    <p class="text-xs text-muted">{{ __('m09m10.members.edit_scope_hint') }} <a class="font-semibold text-primary-700 hover:underline" href="{{ route('team.index', ['tab' => 'scope']) }}#assignments">{{ __('messages.team.tabs.scope') }}</a></p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.save') }}</button>
                    </div>
                </form>
                @unless ($member->is(auth()->user()) || $row->status === 'revoked')
                    <form method="POST" action="{{ route('team.members.status', [$member, 'revoke']) }}" class="border-t border-line pt-4 space-y-2">
                        @csrf
                        <h3 class="text-sm font-semibold text-ink">{{ __('m09m10.members.revoke_title') }}</h3>
                        <p class="text-xs text-muted">{{ __('m09m10.members.revoke_hint') }}</p>
                        <x-form-field name="reason" :label="__('m09m10.common.reason')" required maxlength="500" />
                        <button type="submit" class="sf-btn sf-btn-danger sf-btn-sm">{{ __('m09m10.members.actions.revoke') }}</button>
                    </form>
                @endunless
            </div>
        </x-m09m10.dialog>
        @if ($row->status === 'active' && ! $member->is(auth()->user()))
            <x-m09m10.dialog name="m09-suspend-{{ $row->id }}" maxWidth="md">
                <form method="POST" action="{{ route('team.members.status', [$member, 'suspend']) }}" class="p-6 space-y-4">
                    @csrf
                    <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.members.suspend_title', ['name' => $member->name]) }}</h2>
                    <p class="text-xs text-muted">{{ __('m09m10.members.suspend_hint') }}</p>
                    <x-form-field name="reason" :label="__('m09m10.common.reason_optional')" maxlength="500" />
                    <div class="flex justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m09m10.members.actions.suspend') }}</button>
                    </div>
                </form>
            </x-m09m10.dialog>
        @endif
    @endif
@endforeach

@foreach ($inactiveWork as $item)
    @if ($item['work']['total'] > 0 && $can['members'])
        <x-m09m10.dialog name="m09-reassign-{{ $item['member']->id }}" maxWidth="md">
            <form method="POST" action="{{ route('team.members.reassign', $item['member']) }}" class="p-6 space-y-4">
                @csrf
                <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.members.reassign_title', ['name' => $item['member']->name]) }}</h2>
                <p class="text-xs text-muted">{{ __('m09m10.members.open_breakdown', ['o' => $item['work']['opportunities'], 't' => $item['work']['tasks'], 'i' => $item['work']['inquiries'], 'v' => $item['work']['visits']]) }}</p>
                <x-form-field name="to_user_id" type="select" :label="__('m09m10.members.reassign_to')" required placeholder="—" :options="$activeMembers->reject(fn ($am) => $am->id === $item['member']->id)->pluck('name', 'id')->all()" />
                <div class="flex justify-end gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m09m10.members.actions.reassign') }}</button>
                </div>
            </form>
        </x-m09m10.dialog>
    @endif
@endforeach
