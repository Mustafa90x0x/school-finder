{{-- موضعا النطاق (لوحة التصميم ص 2): الفرع والعام يُعرضان ولا يُرشّحان في هذه النسخة — معطّلان بسبب ظاهر.
     المؤسسة تُبدَّل من أعلى القائمة الجانبية، والعام من مُبدّل الرأس. --}}
<div class="flex flex-wrap items-center gap-2">
    <span class="text-xs text-muted">{{ __('m01m02.scope.label') }}</span>
    <button type="button" class="sf-chip" aria-disabled="true" title="{{ __('m01m02.scope.branch_why') }}" aria-describedby="sf-scope-why">
        {{ __('m01m02.scope.branch', ['value' => \App\Support\PanelContext::branchScopeLabel()]) }}
    </button>
    <button type="button" class="sf-chip" aria-disabled="true" title="{{ __('m01m02.scope.year_why') }}" aria-describedby="sf-scope-why">
        {{ __('m01m02.scope.year', ['value' => \App\Support\PanelContext::selectedYear()?->name ?? '—']) }}
    </button>
    <span id="sf-scope-why" class="text-xs text-muted">{{ __('m01m02.scope.why') }}</span>
</div>
