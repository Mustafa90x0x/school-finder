{{-- فروع التعيين بصيغة ScopeAssignmentRequest: branches[_all]=1 أو branches[{id}]=1. يتطلب x-data فيه all. --}}
@php $picked = array_map('strval', is_array($current) ? $current : []); @endphp
<fieldset class="space-y-2">
    <legend class="sf-label">{{ __('m09m10.invitations.scope') }} <span class="text-red-500" aria-hidden="true">*</span></legend>
    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="branches[_all]" value="1" x-model="all" class="rounded border-line" @checked($current === null)>
        {{ __('m09m10.common.all_branches') }}
    </label>
    <div class="flex flex-wrap gap-x-4 gap-y-2 ps-1" :class="all && 'opacity-50'">
        @foreach ($branches as $b)
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="branches[{{ $b->id }}]" value="1" :disabled="all" class="rounded border-line" @checked(in_array((string) $b->id, $picked, true))>
                {{ $b->name }}
            </label>
        @endforeach
    </div>
    <p class="sf-hint">{{ __('m09m10.invitations.scope_hint') }}</p>
</fieldset>
