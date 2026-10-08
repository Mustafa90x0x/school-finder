{{--
    صف إعداد: العنوان + الملخص (من القيم الحالية؛ [ ] = قرار معلق) + شارة التطبيق + «تعديل».
    «تعديل» يفتح حواراً بحقول الصف ويحفظها جزئياً (PATCH settings.pages.update)، أو يُعطَّل بسبب مكتوب.
--}}
@php
    $rowId = 'm11-row-'.$page.'-'.$row['key'];
    $fields = $row['fields'] ?? [];
    // ما يحرره الحوار: الحقول الأساسية + المفاتيح القديمة الملحقة بالصف (extra).
    $editFields = $row['edit_fields'] ?? $fields;
    $unenforced = collect($editFields)->reject(fn ($k) => $pages->fieldEnforced($row, $k))->values()->all();
    $locked = $row['locked'] ?? null;
    $lockReason = $locked ? __('m11.locked.'.$locked) : null;
    $showEdit = (! ($cardEdit ?? false) && $editFields !== []) || $locked || isset($row['link']) || isset($row['anchor']) || ($row['button'] ?? null);
@endphp
<div class="m11-row" id="{{ $rowId }}" @if ($editFields !== [] && ! $locked && ! ($cardEdit ?? false)) x-data @endif>
    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-1.5">
            <span class="font-medium text-ink text-sm">{{ $row['title'] }}</span>
        @if ($fields !== [])
                @if (! $row['adopted'] && ! $row['bracketed'] && ! $locked)
                    <span class="m11-chip m11-chip-amber" title="{{ __('m11.number_rule') }}">{{ __('m11.not_adopted') }}</span>
                @endif
                @if (($row['enforced'] ?? true) === false && ! $locked && $row['adopted'])
                    <span class="m11-chip" title="{{ __('m11.not_enforced_hint') }}">{{ __('m11.not_enforced') }}</span>
                @endif
        @endif
        </div>
        <div class="text-xs text-muted leading-relaxed mt-0.5">{{ $row['summary'] }}</div>
        @if (\Illuminate\Support\Facades\Lang::has('m11.rows.'.$page.'.'.$row['key'].'_note'))
            <div class="text-[11px] text-muted leading-[1.8] mt-1">{{ __('m11.rows.'.$page.'.'.$row['key'].'_note') }}</div>
        @endif
        @foreach ($row['readonly_notes'] ?? [] as $roNote)
            <div class="text-[11px] text-muted leading-[1.8] mt-1" data-readonly-stored>{{ $roNote }}</div>
        @endforeach
        @if ($locked)
            <div id="{{ $rowId }}-why" class="flex items-center gap-1 text-[11px] text-muted mt-1"><x-icon name="lock" class="w-3 h-3 shrink-0" />{{ $lockReason }}</div>
        @endif
    </div>
    @if ($showEdit)
        <div class="shrink-0">
            @if (isset($row['link']) && $row['link'] === 'team')
                <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ route('team.index', ['tab' => 'roles']) }}">{{ __('m11.edit') }}</a>
            @elseif (isset($row['anchor']))
                <a class="sf-btn sf-btn-secondary sf-btn-sm" href="#{{ $row['anchor'] }}">{{ __('m11.open') }}</a>
            @elseif ($locked)
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ $lockReason }}" aria-describedby="{{ $rowId }}-why">
                    @if ($locked === 'stages_fixed') {{ __('m11.rows.leads.reorder') }} @else {{ __('m11.edit') }} @endif
                </button>
            @else
                @include('settings.pages._editbtn', ['dlgRow' => $row['key']])
                @if ($canManage)
                    @include('settings.pages._dialog', ['dlgRow' => $row['key'], 'dlgTitle' => $row['title'], 'dlgFields' => $editFields, 'dlgUnenforced' => ($row['enforced'] ?? true) === false ? [] : $unenforced, 'dlgNote' => ($row['enforced'] ?? true) === false ? __('m11.not_enforced_hint') : null])
                @endif
            @endif
        </div>
    @endif
</div>
