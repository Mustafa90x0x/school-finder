{{-- S02 الفروع والهيكل (ص 63) — القوائم المرجعية الموحدة. --}}
@php
    $badgeColor = ['active' => 'green', 'default' => 'green', 'inactive' => 'gray', 'ended' => 'gray', 'published' => 'teal', 'unpublished' => 'gray'];
@endphp
<div class="m11-grid">
    <div class="space-y-4 min-w-0">
        @if ($errors->has('structure_form'))
            <div class="rounded-xl bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-700" role="alert">{{ $errors->first('structure_form') }}</div>
        @endif
        <section class="sf-card overflow-hidden" aria-label="{{ __('settings_tabs.structure') }}">
            <div class="flex items-center gap-2 px-5 py-3 bg-[#FAF8F4] border-b border-line text-xs">
                <x-icon name="info" class="w-4 h-4 shrink-0" />
                <span class="flex-1">{{ __('m11.structure.intro') }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="m11-table">
                    <thead>
                        <tr>@foreach (__('m11.structure.cols') as $i => $col)<th>@if ($i === 4)<span class="sr-only">{{ $col }}</span>@else{{ $col }}@endif</th>@endforeach</tr>
                    </thead>
                    <tbody>
                    @forelse ($items as $item)
                        <tr x-data>
                            <td class="font-semibold">{{ $item['name'] }}</td>
                            <td>{{ __('m11.structure.kinds.'.$item['kind']) }}</td>
                            <td><x-badge :color="$badgeColor[$item['status']] ?? 'gray'">{{ __('m11.structure.status.'.$item['status']) }}</x-badge></td>
                            <td class="text-xs">
                                @if ($item['kind'] === 'branch')
                                    <span class="bidi-ltr">{{ $item['scope'] ?? __('m11.structure.no_grades') }}</span>
                                    @if ($item['grades_count'] > 1)<span class="text-muted"> · {{ __('m11.structure.grades_count', ['n' => $item['grades_count']]) }}</span>@endif
                                @elseif ($item['kind'] === 'program')
                                    {{ __('m11.structure.program_note') }}
                                @else
                                    {{ $item['scope'] ?? '—' }}
                                @endif
                            </td>
                            <td class="text-left">
                                @if ($item['kind'] === 'program')
                                    <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ route('organization.index', ['tab' => 'programs']) }}" title="{{ __('m11.structure.program_reason') }}">{{ __('m11.edit') }}</a>
                                @elseif (! $canManage)
                                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ __('m11.no_manage_reason') }}">{{ __('m11.edit') }}</button>
                                @elseif (! $item['editable'])
                                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ $item['kind'] === 'year' ? __('m11.structure.needs_all_branches') : __('m11.structure.out_of_scope_reason') }}">{{ __('m11.edit') }}</button>
                                @else
                                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="$refs.dlg.showModal()">{{ __('m11.edit') }}</button>
                                    @include('settings.pages._structure_dialog', ['kind' => $item['kind'], 'model' => $item['model']])
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-8">{{ __('m11.empty.structure.0') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @include('settings.pages._aside', ['title' => __('m11.structure.rules_title'), 'kv' => collect(__('m11.structure.rules'))->map(fn ($r) => [$r[0], e($r[1])])->all(), 'text' => __('m11.structure.rules_note')])
    </div>
    <aside class="space-y-4">
        @include('settings.pages._aside', ['title' => __('m11.structure.readers_title'), 'kv' => collect(__('m11.structure.readers'))->map(fn ($r) => [$r[0], e($r[1])])->all()])
        <section class="sf-card p-5" x-data>
            <h2 class="font-display font-semibold text-[15px]">{{ __('m11.structure.add_title') }}</h2>
            <p class="text-xs text-muted leading-[1.8] mt-2.5">{{ __('m11.structure.add_text') }}</p>
            <div class="flex flex-wrap gap-2 mt-2">
                @php $why = ! $canManage ? __('m11.no_manage_reason') : (! $coversAll ? __('m11.structure.needs_all_branches') : null); @endphp
                <div x-data>
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @if ($why) disabled title="{{ $why }}" @else @click="$refs.dlg.showModal()" @endif>{{ __('m11.structure.add_branch') }}</button>
                    @unless ($why) @include('settings.pages._structure_dialog', ['kind' => 'branch', 'model' => null]) @endunless
                </div>
                <div x-data>
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @if ($why) disabled title="{{ $why }}" @else @click="$refs.dlg.showModal()" @endif>{{ __('m11.structure.add_year') }}</button>
                    @unless ($why) @include('settings.pages._structure_dialog', ['kind' => 'year', 'model' => null]) @endunless
                </div>
            </div>
            <p class="text-[11px] text-muted mt-2">{{ __('m11.structure.grades_hint') }} <a href="{{ route('seats.index') }}">M05</a></p>
            @if (\App\Services\PermissionScopeService::can(auth()->user(), 'M06', 'export'))
                <a class="sf-btn sf-btn-ghost sf-btn-sm mt-1" href="{{ route('settings.structure.export') }}">{{ __('m11.structure.export') }}</a>
            @endif
        </section>
    </aside>
</div>
