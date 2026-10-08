{{--
    جدول بيانات عام — رؤوس · صفوف · حالة فارغة · حالة تحميل · تمرير أفقي داخل بطاقته (RTL).

    نمط بسيط (القيم بـ data_get):
        <x-data-table
            :columns="[['key' => 'reference', 'label' => 'الرقم'], ['key' => 'branch.name', 'label' => 'الفرع']]"
            :rows="$rows"
            :row-actions="fn ($row) => view('leads._row_actions', ['row' => $row])"
            :caption="__('…')" />

    نمط حر (صفوف مخصّصة — للخلايا المركبة):
        <x-data-table :columns="$columns" :empty="$rows->isEmpty()">
            @foreach ($rows as $row) <tr> … </tr> @endforeach
        </x-data-table>

    columns: key · label · class (اختياري) · align (start|center|end) · sr (تسمية مخفية بصرياً).
    row-actions: دالة تعيد Htmlable/نصاً لعمود إجراءات أخير — لا منطق عمل داخل المكون.
    كل التبويبات بلا محتوى فارغ: empty-title / empty-hint، و loading يعرض هيكل التحميل.
--}}
@props([
    'columns' => [],
    'rows' => null,
    'rowActions' => null,
    'actionsLabel' => null,
    'loading' => false,
    'empty' => null,
    'emptyTitle' => null,
    'emptyHint' => null,
    'emptyIcon' => 'document',
    'caption' => null,
    'minWidth' => null,
])

@php
    $hasRowsProp = $rows !== null;
    $rowsList = $hasRowsProp ? collect($rows instanceof \Illuminate\Contracts\Pagination\Paginator ? $rows->items() : $rows) : null;
    $isEmpty = $empty ?? ($hasRowsProp ? $rowsList->isEmpty() : trim((string) $slot) === '');
    $alignClass = fn ($align) => match ($align) {
        'center' => 'text-center',
        'end' => 'text-left',
        default => 'text-right',
    };
@endphp

<div {{ $attributes->merge(['class' => 'w-full']) }}>
    @if ($loading)
        <div class="p-4"><x-state-loading :rows="3" /></div>
    @elseif ($isEmpty)
        <x-state-empty :title="$emptyTitle" :hint="$emptyHint" :icon="$emptyIcon">
            @isset($emptyActions)
                <x-slot name="actions">{{ $emptyActions }}</x-slot>
            @endisset
        </x-state-empty>
    @else
        <div class="overflow-x-auto" role="region" tabindex="0" aria-label="{{ $caption ?? __('messages.ui.table_region') }}">
            <table class="sf-table" @if ($minWidth) style="min-width: {{ $minWidth }}" @endif>
                @if ($caption)
                    <caption class="sr-only">{{ $caption }}</caption>
                @endif
                <thead>
                    <tr>
                        @foreach ($columns as $column)
                            <th scope="col" class="{{ $alignClass($column['align'] ?? null) }} {{ $column['class'] ?? '' }}">
                                @if (! empty($column['sr']))
                                    <span class="sr-only">{{ $column['label'] ?? '' }}</span>
                                @else
                                    {{ $column['label'] ?? '' }}
                                @endif
                            </th>
                        @endforeach
                        @if ($rowActions)
                            <th scope="col" class="text-left"><span class="sr-only">{{ $actionsLabel ?? __('messages.common.actions') }}</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @if ($hasRowsProp)
                        @foreach ($rowsList as $row)
                            <tr>
                                @foreach ($columns as $column)
                                    <td class="{{ $alignClass($column['align'] ?? null) }} {{ $column['class'] ?? '' }}">{{ data_get($row, $column['key'] ?? '') }}</td>
                                @endforeach
                                @if ($rowActions)
                                    <td class="text-left whitespace-nowrap">{{ $rowActions($row) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    @else
                        {{ $slot }}
                    @endif
                </tbody>
            </table>
        </div>
    @endif

    @isset($footer)
        {{ $footer }}
    @endisset
</div>
