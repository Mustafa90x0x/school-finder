{{--
    الدور + نطاق الفروع للدعوة (S-1: «كل الفروع» إشارة صريحة؛ قائمة فارغة مرفوضة لا تُوسَّع).
    $prefix · $roleId · $scope (null = كل الفروع، [] = لم يُحدد بعد).
--}}
@php
    $scope = $scope ?? [];
    $all = old('all_branches', $scope === null ? '1' : null) ? true : false;
    $picked = array_map('strval', (array) old('branches', is_array($scope) ? $scope : []));
@endphp
<x-form-field name="role_id" type="select" :label="__('m09m10.invitations.role')" required :value="$roleId" placeholder="—"
    :options="$roles->pluck('name', 'id')->all()" />
<fieldset class="space-y-2" x-data="{ all: @js($all) }">
    <legend class="sf-label">{{ __('m09m10.invitations.scope') }} <span class="text-red-500" aria-hidden="true">*</span></legend>
    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="all_branches" value="1" x-model="all" class="rounded border-line text-primary-600" @checked($all)>
        {{ __('m09m10.common.all_branches') }}
    </label>
    <div class="flex flex-wrap gap-x-4 gap-y-2 ps-1" :class="all && 'opacity-50'">
        @foreach ($branches as $b)
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="branches[]" value="{{ $b->id }}" :disabled="all" class="rounded border-line text-primary-600" @checked(in_array((string) $b->id, $picked, true))>
                {{ $b->name }}
            </label>
        @endforeach
    </div>
    <p class="sf-hint">{{ __('m09m10.invitations.scope_hint') }}</p>
    @error('branches')<p class="sf-error-text">{{ $message }}</p>@enderror
</fieldset>
