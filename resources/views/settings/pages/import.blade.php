{{-- S10 الاستيراد والتصدير (ص 73) — CSV: القالب ← الرفع ← المطابقة ← معاينة الأخطاء ← الاعتماد. --}}
@php
    $shown = $current ?? $lastImport;
    $step = ! $current ? 1 : ($current->status !== 'preview' ? 5 : ($current->mapping_confirmed ? 4 : 3));
    $anyImport = collect($canImport)->contains(true);
@endphp
<div class="m11-grid">
    <div class="space-y-4 min-w-0">
        <section class="sf-card overflow-hidden" aria-labelledby="m11-import">
            <div class="p-5 space-y-4">
                <div>
                    <h2 id="m11-import" class="font-display font-semibold text-base">{{ __('m11.import.title') }}</h2>
                    <p class="text-xs text-muted mt-0.5 mb-0">{{ __('m11.import.hint') }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach (array_keys($templates) as $entity)
                        <a class="sf-btn sf-btn-secondary" href="{{ route('settings.import.template', $entity) }}" download>{{ __('m11.import.template.'.$entity) }}</a>
                    @endforeach
                </div>

                @if ($errors->has('import_form'))
                    <div class="rounded-xl bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-700" role="alert">{{ $errors->first('import_form') }}</div>
                @endif

                <form method="POST" action="{{ route('settings.import.upload') }}" enctype="multipart/form-data" class="m11-drop space-y-3" x-data="{ name: '' }">
                    @csrf
                    <div class="font-semibold text-sm">{{ __('m11.import.drop') }}</div>
                    <p class="text-xs text-muted m-0">{{ __('m11.import.drop_hint', ['max' => number_format($maxRows)]) }} · {{ __('m11.import.xlsx_unsupported') }}</p>
                    <div class="flex flex-wrap items-center justify-center gap-2">
                        <label class="sr-only" for="imp-entity">{{ __('m11.import.entity_label') }}</label>
                        <select id="imp-entity" name="entity" class="sf-input m11-select w-auto!" @disabled(! $anyImport)>
                            @foreach ($canImport as $entity => $ok)
                                <option value="{{ $entity }}" @disabled(! $ok)>{{ __('m11.import.entity.'.$entity) }}@unless ($ok) — {{ __('m11.import.no_permission') }}@endunless</option>
                            @endforeach
                        </select>
                        <label class="sf-btn sf-btn-primary @if (! $anyImport) opacity-60 pointer-events-none @endif" for="imp-file">{{ __('m11.import.choose') }}</label>
                        <input id="imp-file" type="file" name="file" accept=".csv,text/csv" class="sr-only" required @change="name = $event.target.files[0]?.name || ''" @disabled(! $anyImport)>
                        <span class="text-xs bidi-ltr" x-text="name"></span>
                        <button class="sf-btn sf-btn-secondary" @disabled(! $anyImport) @if (! $anyImport) title="{{ __('m11.import.no_permission') }}" @endif>{{ __('m11.import.upload') }}</button>
                    </div>
                    @error('file')<p class="sf-error-text">{{ $message }}</p>@enderror
                </form>

                @unless ($shown)
                    <div class="rounded-xl bg-[#FAF8F4] p-4 text-center" data-import-empty>
                        <div class="font-semibold text-sm">{{ __('m11.empty.import.0') }}</div>
                        <p class="text-xs text-muted mt-1 mb-0">{{ __('m11.empty.import.1') }}</p>
                    </div>
                @endunless
                @if ($shown)
                    <div class="rounded-xl bg-[#FAF8F4] p-4">
                        <div class="font-semibold text-xs mb-1">
                            @if ($current)
                                {{ __('m11.import.current', ['file' => $current->filename, 'entity' => __('m11.import.entity.'.$current->entity)]) }}
                            @else
                                {{ __('m11.import.last', ['when' => $shown->created_at->diffForHumans()]) }} · <span class="bidi-ltr">{{ $shown->filename }}</span>
                            @endif
                            · <x-badge :color="$shown->status === 'committed' ? 'green' : ($shown->status === 'preview' ? 'amber' : 'gray')">{{ __('m11.import.status.'.$shown->status) }}</x-badge>
                        </div>
                        <div class="m11-kv"><span class="text-muted">{{ __('m11.import.read_rows') }}</span><span class="font-semibold">{{ number_format($shown->total_rows) }}</span></div>
                        <div class="m11-kv"><span class="text-muted">{{ __('m11.import.mapping') }}</span><span class="font-semibold">{{ $shown->mapping_confirmed ? __('m11.import.mapping_manual') : __('m11.import.mapping_auto') }}</span></div>
                        @if ($shown->status === 'committed')
                            <div class="m11-kv"><span class="text-muted">{{ __('m11.import.imported') }}</span><span class="font-semibold">{{ number_format($shown->imported_rows) }}</span></div>
                        @else
                            <div class="m11-kv"><span class="text-muted">{{ __('m11.import.valid') }}</span><span class="font-semibold">{{ number_format($shown->valid_rows) }}</span></div>
                        @endif
                        <div class="m11-kv"><span class="text-muted">{{ __('m11.import.rejected') }}</span><span class="font-semibold">{{ __('m11.import.rejected_value', ['n' => number_format($shown->rejected_rows)]) }}</span></div>
                        <div class="flex flex-wrap justify-end gap-2 mt-3">
                            @if ($shown->rejected_rows > 0 && $shown->status !== 'discarded' && ($canImport[$shown->entity] ?? false))
                                <a class="sf-btn sf-btn-secondary" href="{{ route('settings.import.errors', $shown) }}">{{ __('m11.import.download_errors') }}</a>
                            @endif
                            @if (! $current && $shown->status === 'preview')
                                <a class="sf-btn sf-btn-secondary" href="{{ route('settings.index', ['tab' => 'import', 'import' => $shown->id]) }}">{{ __('m11.open') }}</a>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($current && $current->status === 'preview' && ($canImport[$current->entity] ?? false))
                    <form method="POST" action="{{ route('settings.import.mapping', $current) }}" class="rounded-xl border border-line p-4 space-y-3">
                        @csrf @method('PATCH')
                        <div>
                            <h3 class="font-semibold text-sm m-0">{{ __('m11.import.map_title') }}</h3>
                            <p class="text-xs text-muted m-0">{{ __('m11.import.map_hint') }}</p>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach ($templates[$current->entity] as $column => $meta)
                                <div>
                                    <label class="sf-label" for="map-{{ $column }}">{{ __('m11.import.columns.'.$column) }} <span class="bidi-ltr text-muted text-[11px]">{{ $column }}</span> @if ($meta['required'])<span class="text-red-700 text-[11px]">· {{ __('m11.import.required_mark') }}</span>@endif</label>
                                    <select id="map-{{ $column }}" name="mapping[{{ $column }}]" class="sf-input">
                                        <option value="">{{ __('m11.import.map_none') }}</option>
                                        @foreach ($current->headers ?? [] as $i => $header)
                                            <option value="{{ $i }}" @selected(($current->mapping[$column] ?? null) === $i)>{{ $header }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex justify-end"><button class="sf-btn sf-btn-secondary">{{ __('m11.import.map_save') }}</button></div>
                    </form>

                    @if ($current->rejected_rows > 0)
                        <div class="rounded-xl border border-line p-4">
                            <h3 class="font-semibold text-sm m-0 mb-2">{{ __('m11.import.errors_title') }}</h3>
                            <ul class="space-y-1.5 text-xs list-none p-0 m-0">
                                @foreach (collect($current->row_errors)->take(50) as $i => $reasons)
                                    <li><span class="font-semibold">{{ __('m11.import.row', ['n' => (int) $i + 2]) }}:</span> {{ implode(' • ', (array) $reasons) }}</li>
                                @endforeach
                            </ul>
                            @if (count($current->row_errors ?? []) > 50)
                                <p class="text-xs text-muted mt-2 mb-0">{{ __('m11.import.errors_more', ['n' => count($current->row_errors) - 50]) }}</p>
                            @endif
                        </div>
                    @endif

                    <div class="flex flex-wrap justify-end gap-2">
                        <form method="POST" action="{{ route('settings.import.discard', $current) }}">@csrf<button class="sf-btn sf-btn-secondary">{{ __('m11.import.discard') }}</button></form>
                        <form method="POST" action="{{ route('settings.import.commit', $current) }}" onsubmit="return confirm(@js(__('m11.import.confirm_commit', ['n' => $current->valid_rows])))">
                            @csrf
                            <button class="sf-btn sf-btn-primary" @disabled($current->valid_rows === 0) @if ($current->valid_rows === 0) title="{{ __('m11.import.nothing_valid') }}" @endif>{{ __('m11.import.commit', ['n' => number_format($current->valid_rows)]) }}</button>
                        </form>
                    </div>
                @endif
            </div>
            <div class="m11-warn"><x-icon name="alert" class="w-4 h-4 shrink-0" />{{ __('m11.import.warning') }}</div>
        </section>

        <section class="sf-card p-5" aria-labelledby="m11-export">
            <h2 id="m11-export" class="font-display font-semibold text-base">{{ __('m11.import.export_title') }}</h2>
            @foreach (__('m11.import.export_rows') as [$k, $v])
                <div class="m11-row"><div><div class="font-medium text-sm">{{ $k }}</div><div class="text-xs text-muted">{{ $v }}</div></div></div>
            @endforeach
            <div class="flex flex-wrap gap-2 mt-3">
                @foreach ($exports as $entity => $ex)
                    @if ($ex['allowed'])
                        <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ $ex['url'] }}">{{ __('m11.import.export_entity.'.$entity) }} · CSV</a>
                    @else
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ __('m11.import.export_denied', ['key' => $ex['key']]) }}">{{ __('m11.import.export_entity.'.$entity) }} · CSV</button>
                    @endif
                @endforeach
            </div>
        </section>
    </div>
    <aside class="space-y-4">
        <section class="sf-card p-5">
            <h2 class="font-display font-semibold text-[15px]">{{ __('m11.import.steps_title') }}</h2>
            <ol class="list-none p-0 m-0">
                @foreach (__('m11.import.steps') as $i => $label)
                    <li class="m11-kv" @if ($i + 1 === $step) aria-current="step" @endif>
                        <span class="{{ $i + 1 === $step ? 'text-primary-700 font-semibold' : 'text-muted' }}">{{ $i + 1 }}</span>
                        <span class="font-medium {{ $i + 1 < $step ? 'text-muted line-through' : '' }}">{{ $label }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
        @include('settings.pages._aside', ['title' => __('m11.import.dedupe_title'), 'text' => __('m11.import.dedupe_text')])
        @include('settings.pages._aside', ['title' => __('m11.import.scope_title'), 'text' => __('m11.import.scope_text')])
        @if ($history->count() > 1)
            <section class="sf-card p-5">
                <h2 class="font-display font-semibold text-[15px]">{{ __('m11.import.history') }}</h2>
                @foreach ($history as $h)
                    <div class="m11-kv"><a class="bidi-ltr" href="{{ route('settings.index', ['tab' => 'import', 'import' => $h->id]) }}">{{ \Illuminate\Support\Str::limit($h->filename, 28) }}</a><span class="text-xs">{{ __('m11.import.status.'.$h->status) }}</span></div>
                @endforeach
            </section>
        @endif
    </aside>
</div>
