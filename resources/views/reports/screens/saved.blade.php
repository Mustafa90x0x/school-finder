{{-- M08 S08 التقارير المحفوظة (ص 52). يخزّن الإعداد لا النتائج؛ الجدولة معطّلة لغياب مسار بريد فعلي. --}}
@php
$cols = 'grid-cols-[minmax(7rem,1.5fr)_88px_minmax(6.5rem,1.4fr)_84px_88px_182px]';
@endphp

<div class="pt-4 pb-3 flex flex-wrap items-center gap-2">
    @foreach (['mine', 'team', 'scheduled'] as $seg)
        <a href="{{ route('reports.index', ['tab' => 'saved', 'segment' => $seg]) }}"
           class="sf-chip {{ $segment === $seg ? 'sf-chip-active' : '' }}"
           aria-pressed="{{ $segment === $seg ? 'true' : 'false' }}"
           @if ($seg === 'scheduled') title="{{ __('m08.why.schedule') }}" @endif>
            {{ __('m08.saved.segments.'.$seg) }} <span class="sf-chip-count">{{ $counts[$seg] }}</span>
        </a>
    @endforeach
    <span class="flex-grow"></span>
    <span class="text-xs text-muted">{{ __('m08.stamp.updated', ['time' => __('m08.stamp.today_at', ['time' => now()->format('H:i')])]) }}</span>
    {{-- سبب تعطيل «استيراد إعداد» و«جدولة» ظاهر لا مخفي في title فقط. --}}
    <p class="basis-full text-xs text-muted leading-relaxed">
        <span id="m08-why-import">{{ __('m08.saved.why_import') }}</span>
        <span id="m08-why-schedule">{{ __('m08.saved.why_schedule') }}</span>
    </p>
</div>

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full">
        <section class="sf-card overflow-hidden" role="table" aria-label="{{ __('m08.tabs.saved') }}">
            <div class="m08-info"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="flex-1">{{ __('m08.saved.note') }}</span></div>
            @if ($reports->isEmpty())
                <div class="m08-empty">
                    <span class="text-muted flex"><x-icon name="document" class="w-6 h-6" /></span>
                    <h2 class="font-display">{{ __('m08.saved.empty_title') }}</h2>
                    <p>{{ $segment === 'scheduled' ? __('m08.saved.empty_scheduled') : ($segment === 'team' ? __('m08.saved.empty_team') : __('m08.saved.empty_hint')) }}</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <div class="min-w-[44rem]">
                        <div role="row" class="grid {{ $cols }} gap-2 px-4 py-2.5 border-b border-line bg-[#FAF8F4] text-xs font-semibold text-muted">
                            @foreach (__('m08.saved.cols') as $label)<div role="columnheader">{{ $label }}</div>@endforeach
                            <div role="columnheader"><span class="sr-only">{{ __('m08.actions.open') }}</span></div>
                        </div>
                        @foreach ($reports as $item)
                            @php $r = $item['model']; @endphp
                            <div role="row" class="grid {{ $cols }} gap-2 items-center px-4 py-3 border-b border-[#EEEBE4] last:border-b-0 text-[13px]">
                                <div role="cell">
                                    <span class="font-semibold">{{ $r->name }}</span>
                                    <div class="text-xs text-muted">{{ __('m08.tabs.'.$r->tab) }} · {{ $r->visibility === 'team' ? __('m08.saved.shared') : __('m08.saved.private') }}</div>
                                </div>
                                <div role="cell">{{ $r->owner?->name ?? '—' }}</div>
                                <div role="cell" class="text-xs">{{ $item['scope'] }}</div>
                                <div role="cell" class="text-muted">
                                    @if ($r->last_run_at)
                                        {{ $r->last_run_at->isToday() ? __('m08.stamp.today_at', ['time' => $r->last_run_at->format('H:i')]) : $r->last_run_at->translatedFormat('j M H:i') }}
                                    @else
                                        {{ __('m08.saved.never_run') }}
                                    @endif
                                </div>
                                <div role="cell"><span class="sf-badge badge-gray">{{ __('m08.saved.no_schedule') }}</span></div>
                                <div role="cell" class="flex gap-1 items-center">
                                    <a href="{{ route('reports.saved.open', $r->id) }}" class="sf-btn sf-btn-secondary sf-btn-sm !px-2">{{ __('m08.actions.open') }}</a>
                                    @if ($canExport)
                                        <a href="{{ route('reports.saved.export', $r->id) }}" class="sf-btn sf-btn-secondary sf-btn-sm !px-2">{{ __('m08.actions.download') }}</a>
                                    @else
                                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm !px-2" disabled aria-disabled="true" title="{{ __('m08.why.no_export') }}">{{ __('m08.actions.download') }}</button>
                                    @endif
                                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm !px-2" disabled aria-disabled="true" title="{{ __('m08.why.schedule') }}" aria-describedby="m08-why-schedule">{{ __('m08.actions.schedule') }}</button>
                                    @if ($item['mine'])
                                        <div class="relative" x-data="{ open: false }" @keydown.escape="open = false" @click.outside="open = false">
                                            <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm !px-1.5" :aria-expanded="open.toString()" aria-haspopup="true" @click="open = ! open" aria-label="{{ __('m08.actions.rename') }} / {{ __('m08.actions.delete') }}">
                                                <x-icon name="more" class="w-4 h-4" />
                                            </button>
                                            <div x-show="open" x-cloak style="display:none" class="absolute z-30 mt-1 end-0 min-w-44 sf-card p-1 shadow-pop" role="menu">
                                                <button type="button" role="menuitem" class="sf-menu-item w-full text-right" @click="open = false; $dispatch('sf-confirm-open', 'm08-rename-{{ $r->id }}')">{{ __('m08.actions.rename') }}</button>
                                                <button type="button" role="menuitem" class="sf-menu-item w-full text-right" @click="open = false; $dispatch('sf-confirm-open', 'm08-share-{{ $r->id }}')">{{ $r->visibility === 'team' ? __('m08.actions.unshare') : __('m08.actions.share') }}</button>
                                                <button type="button" role="menuitem" class="sf-menu-item w-full text-right text-red-700" @click="open = false; $dispatch('sf-confirm-open', 'm08-delete-{{ $r->id }}')">{{ __('m08.actions.delete') }}</button>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        @include('reports.partials.aside-card', [
            'title' => __('m08.saved.stores'),
            'rows' => [
                [__('m08.saved.stores_screen'), __('m08.saved.stores_screen_v')],
                [__('m08.saved.stores_filters'), __('m08.saved.stores_filters_v')],
                [__('m08.saved.stores_basis'), __('m08.saved.stores_basis_v')],
                [__('m08.saved.stores_results'), __('m08.saved.stores_results_v'), null, 'text-muted'],
            ],
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.saved.scheduling'),
            'rows' => [
                [__('m08.saved.sched_who'), __('m08.saved.sched_who_v')],
                [__('m08.saved.sched_channel'), __('m08.saved.sched_channel_v'), null, 'text-amber-700'],
            ],
            'note' => __('m08.saved.sched_note'),
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.saved.download'),
            'rows' => [
                [__('m08.saved.formats'), __('m08.saved.formats_v')],
                [__('m08.saved.scope'), __('m08.saved.scope_v')],
            ],
            'note' => __('m08.saved.formats_xlsx').' · '.__('m08.saved.download_note'),
        ])
    </aside>
</div>

{{-- حوارات المالك: إعادة التسمية · المشاركة · الحذف (نماذج حقيقية بـ CSRF). --}}
@foreach ($reports->where('mine', true) as $item)
    @php $r = $item['model']; @endphp
    <x-confirmation-dialog :name="'m08-rename-'.$r->id" :action="route('reports.saved.update', $r->id)" method="PATCH"
        :title="__('m08.saved.rename_title')" :message="__('m08.saved.rename_message')" :confirm-label="__('m08.actions.rename')">
        <div>
            <label for="m08-rename-{{ $r->id }}-name" class="sf-label">{{ __('m08.saved.name') }}</label>
            <input id="m08-rename-{{ $r->id }}-name" name="name" type="text" maxlength="120" required class="sf-input w-full" value="{{ $r->name }}">
        </div>
    </x-confirmation-dialog>
    <x-confirmation-dialog :name="'m08-share-'.$r->id" :action="route('reports.saved.update', $r->id)" method="PATCH"
        :title="__('m08.saved.share_title')" :message="__('m08.saved.share_message')"
        :confirm-label="$r->visibility === 'team' ? __('m08.actions.unshare') : __('m08.actions.share')">
        <input type="hidden" name="visibility" value="{{ $r->visibility === 'team' ? 'private' : 'team' }}">
    </x-confirmation-dialog>
    <x-confirmation-dialog :name="'m08-delete-'.$r->id" :action="route('reports.saved.destroy', $r->id)" method="DELETE" tone="danger"
        :title="__('m08.saved.delete_title')" :message="__('m08.saved.delete_message', ['name' => $r->name])" :confirm-label="__('m08.actions.delete')" />
@endforeach
