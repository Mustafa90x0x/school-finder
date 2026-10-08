{{--
    «قيم أخرى»: مفاتيح قديمة محفوظة لا موطن لها في أي صف من صفوف التصميم (كل ما له موطن دلالي نُقل إلى صفه).
    قسم ثانوي مطويّ افتراضيًا؛ القيم تبقى محفوظة وقابلة للتعديل (PATCH settings.pages.update) دون حذف أي مفتاح.
--}}
@if ($others !== [])
    <details class="m11-others sf-card" x-data @if (session('settings_row') === '__others') open @endif aria-labelledby="m11-others-{{ $page }}">
        <summary class="flex items-center justify-between gap-3 px-5 py-3 cursor-pointer select-none">
            <span class="flex items-center gap-2 min-w-0">
                <x-icon name="chevron-down" class="w-3.5 h-3.5 text-muted shrink-0 m11-others-chev" />
                <span id="m11-others-{{ $page }}" class="text-[13px] font-medium text-muted">{{ __('m11.other_values') }}</span>
                <span class="m11-chip">{{ __('m11.other_values_count', ['n' => count($others)]) }}</span>
            </span>
        </summary>
        <div class="px-5 pb-4">
            <div class="flex items-start justify-between gap-3">
                <p class="text-[11px] text-muted leading-[1.8] m-0">
                    {{ __('m11.other_values_hint') }}
                    @if (\Illuminate\Support\Facades\Lang::has('m11.other_values_why.'.$page)) {{ __('m11.other_values_why.'.$page) }} @endif
                </p>
                @include('settings.pages._editbtn', ['dlgRow' => '__others'])
            </div>
            <dl class="mt-1">
                @foreach ($others as $key)
                    <div class="m11-kv text-xs">
                        <dt class="text-muted">{{ $pages->label($key) }}</dt>
                        <dd class="m-0">
                            {{ $pages->displayValue($key, $values[$key]['value'] ?? null) }}
                            @unless ($values[$key]['adopted'] ?? false)
                                <span class="m11-chip m11-chip-amber">{{ __('m11.not_adopted') }}</span>
                            @endunless
                        </dd>
                    </div>
                @endforeach
            </dl>
            @if ($canManage)
                @include('settings.pages._dialog', ['dlgRow' => '__others', 'dlgTitle' => __('m11.other_values'), 'dlgFields' => $others, 'dlgNote' => __('m11.not_enforced_hint')])
            @endif
        </div>
    </details>
@endif
