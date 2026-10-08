{{-- S11 إدارة البيانات (ص 74) — الاحتفاظ + طلبات التصحيح والحذف بمراجعة أثر موثقة. --}}
@php
    $statusColor = ['open' => 'amber', 'approved' => 'blue', 'rejected' => 'gray', 'resolved' => 'green'];
    $impact = $latestDeletion?->impact;
@endphp
<div class="m11-grid">
    <div class="space-y-4 min-w-0">
        @include('settings.pages._rowscard', ['cardTitle' => __('m11.rows.data.card')])

        <section class="sf-card overflow-hidden" aria-labelledby="m11-del-impact">
            <div class="p-5 pb-1">
                <h2 id="m11-del-impact" class="font-display font-semibold text-base">{{ __('m11.data.impact_title') }}</h2>
                {{-- الصفوف الأربعة ثابتة كما في التصميم: نص السياسة دائمًا، وأثر الطلب المحسوب حين يوجد طلب حذف مفتوح. --}}
                <p class="text-xs text-muted mt-0.5" data-impact-state="{{ $impact ? 'request' : 'policy' }}">
                    {{ $impact ? __('m11.data.impact_hint_open', ['ref' => $latestDeletion->opportunity?->reference ?? '—']) : __('m11.data.impact_none') }}
                </p>
                <div class="m11-kv"><span class="text-muted">{{ __('m11.data.impact_rows.linked') }}</span><span class="font-medium">{{ $impact ? __('m11.data.linked_value', $impact) : __('m11.data.impact_policy.linked') }}</span></div>
                <div class="m11-kv"><span class="text-muted">{{ __('m11.data.impact_rows.capacity') }}</span><span class="font-medium">{{ $impact ? (($impact['held_seats'] ?? 0) > 0 ? __('m11.data.capacity_value', ['n' => $impact['held_seats']]) : __('m11.data.capacity_none')) : __('m11.data.impact_policy.capacity') }}</span></div>
                <div class="m11-kv"><span class="text-muted">{{ __('m11.data.impact_rows.reports') }}</span><span class="font-medium">{{ __('m11.data.reports_value') }}</span></div>
                <div class="m11-kv"><span class="text-muted">{{ __('m11.data.impact_rows.audit') }}</span><span class="font-medium">{{ __('m11.data.audit_value') }}</span></div>
            </div>
            <div class="m11-warn"><x-icon name="alert" class="w-4 h-4 shrink-0" />{{ __('m11.data.impact_note') }}</div>
        </section>

        <section class="sf-card p-5" id="data-requests" aria-labelledby="m11-requests" x-data>
            <div class="flex items-center justify-between gap-3">
                <h2 id="m11-requests" class="font-display font-semibold text-base">{{ __('m11.data.requests_title') }}</h2>
                @if ($canManage)
                    <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" @click="$refs.dlg.showModal()" x-init="@js($errors->has('lead_reference') || $errors->has('reason')) && $nextTick(() => $refs.dlg.showModal())">{{ __('m11.data.new_request') }}</button>
                    <dialog x-ref="dlg" class="m11-dialog" aria-labelledby="m11-new-req">
                        <form method="POST" action="{{ route('settings.data_requests.store') }}" class="space-y-3">
                            @csrf
                            <h2 id="m11-new-req" class="font-display font-semibold text-base">{{ __('m11.data.new_request') }}</h2>
                            <div><label class="sf-label" for="dr-type">{{ __('m11.data.field_type') }}</label>
                                <select id="dr-type" name="type" class="sf-input">@foreach (__('m11.data.type') as $k => $l)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $l }}</option>@endforeach</select></div>
                            <div><label class="sf-label" for="dr-lead">{{ __('m11.data.field_lead') }}</label><input id="dr-lead" name="lead_reference" class="sf-input bidi-ltr" required value="{{ old('lead_reference') }}">
                                @error('lead_reference')<p class="sf-error-text">{{ $message }}</p>@enderror @error('opportunity_id')<p class="sf-error-text">{{ $message }}</p>@enderror</div>
                            <div><label class="sf-label" for="dr-reason">{{ __('m11.data.field_reason') }}</label><textarea id="dr-reason" name="reason" class="sf-input" rows="3" required maxlength="2000">{{ old('reason') }}</textarea></div>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" class="sf-btn sf-btn-secondary" @click="$refs.dlg.close()">{{ __('m11.cancel') }}</button>
                                <button type="submit" class="sf-btn sf-btn-primary">{{ __('m11.save') }}</button>
                            </div>
                        </form>
                    </dialog>
                @else
                    <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" disabled title="{{ __('m11.no_manage_reason') }}">{{ __('m11.data.new_request') }}</button>
                @endif
            </div>
            @if ($errors->has('data_form'))<p class="sf-error-text" role="alert">{{ $errors->first('data_form') }}</p>@endif
            @if ($requests->isEmpty())
                <p class="text-xs text-muted py-4 mb-0">{{ __('m11.data.requests_empty') }}</p>
            @else
                <div class="overflow-x-auto mt-3">
                    <table class="m11-table">
                        <thead><tr>@foreach (__('m11.data.cols') as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach ($requests as $r)
                            <tr x-data>
                                <td><div class="font-semibold">{{ __('m11.data.type.'.$r->type) }}</div><div class="text-[11px] text-muted">{{ $r->created_at->translatedFormat('j F Y') }} · {{ $r->requester?->name }}</div></td>
                                <td>@if ($r->opportunity)<a class="bidi-ltr" href="{{ route('leads.show', $r->opportunity) }}">{{ $r->opportunity->reference }}</a>@else <span class="text-muted">{{ __('m11.data.deleted_lead') }}</span>@endif</td>
                                <td class="text-xs max-w-[16rem]">{{ \Illuminate\Support\Str::limit($r->reason, 120) }}@if ($r->review_note)<div class="text-muted mt-1">{{ $r->reviewer?->name }}: {{ \Illuminate\Support\Str::limit($r->review_note, 100) }}</div>@endif</td>
                                <td><x-badge :color="$statusColor[$r->status] ?? 'gray'">{{ __('m11.data.status.'.$r->status) }}</x-badge></td>
                                <td class="whitespace-nowrap">
                                    @if ($r->status === 'open' && $canManage)
                                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="$refs.dlg.showModal()">{{ $r->type === 'deletion' ? __('m11.data.approve') : __('m11.data.resolve') }} / {{ __('m11.data.reject') }}</button>
                                        <dialog x-ref="dlg" class="m11-dialog text-right" aria-labelledby="m11-rev-{{ $r->id }}">
                                            <form method="POST" action="{{ route('settings.data_requests.review', $r) }}" class="space-y-3">
                                                @csrf
                                                <h2 id="m11-rev-{{ $r->id }}" class="font-display font-semibold text-base">{{ __('m11.data.type.'.$r->type) }} · {{ $r->opportunity?->reference }}</h2>
                                                @if ($r->type === 'deletion' && $r->impact)
                                                    <p class="text-xs text-muted">{{ __('m11.data.linked_value', $r->impact) }}</p>
                                                @endif
                                                <div><label class="sf-label" for="rv-{{ $r->id }}">{{ __('m11.data.field_note') }}</label><textarea id="rv-{{ $r->id }}" name="review_note" class="sf-input" rows="3" required maxlength="2000"></textarea></div>
                                                <div class="flex flex-wrap justify-end gap-2 pt-2">
                                                    <button type="button" class="sf-btn sf-btn-secondary" @click="$refs.dlg.close()">{{ __('m11.cancel') }}</button>
                                                    <button name="action" value="reject" class="sf-btn sf-btn-secondary">{{ __('m11.data.reject') }}</button>
                                                    <button name="action" value="{{ $r->type === 'deletion' ? 'approve' : 'resolve' }}" class="sf-btn sf-btn-primary">{{ $r->type === 'deletion' ? __('m11.data.approve') : __('m11.data.resolve') }}</button>
                                                </div>
                                            </form>
                                        </dialog>
                                    @elseif ($r->status === 'approved' && $r->type === 'deletion')
                                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ __('m11.data.execute_reason') }}">{{ __('m11.data.execute') }}</button>
                                    @endif
                                    @if ($r->type === 'correction' && $r->opportunity && $r->status === 'open')
                                        <a class="sf-btn sf-btn-ghost sf-btn-sm" href="{{ route('leads.show', $r->opportunity) }}">{{ __('m11.data.open_lead') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
    <aside class="space-y-4">
        @include('settings.pages._aside', ['title' => __('m11.data.before_title'), 'kv' => collect(__('m11.data.before'))->map(fn ($r) => [$r[0], e($r[1])])->all(), 'text' => __('m11.data.before_note')])
        @include('settings.pages._aside', ['title' => __('m11.data.archive_title'), 'text' => __('m11.data.archive_text')])
        @include('settings.pages._aside', ['title' => __('m11.data.subscription_title'), 'text' => __('m11.data.subscription_text')])
    </aside>
</div>
