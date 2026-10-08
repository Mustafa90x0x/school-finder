{{-- M11 — شاشة إعدادات واحدة من لوحة التصميم (ص 62–75). المحتوى في settings/pages/<page>.blade.php. --}}
@php
    $moduleName = __('messages.module.M11');
    $conflict = session('settings_conflict');
    $permOnly = $page === 'security' && ! $canManage;
    [$emptyTitle, $emptyText] = __('m11.empty.'.$page);
    [$permTitle, $permText] = __('m11.perm.'.$page);
@endphp
<x-app-layout
    :active="'M11'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('settings.index')],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$moduleName">
            <x-slot name="tabs">
                @include('settings._tabbar', ['active' => $page])
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8 pt-1 space-y-4" data-settings-page="{{ $page }}">
        @if ($conflict)
            <section class="sf-card m11-conflict p-4 lg:px-5" role="alert" x-data="{ diff: false }">
                <div class="flex flex-wrap items-center gap-3">
                    <x-badge color="red">{{ __('m11.states.conflict_badge') }}</x-badge>
                    <p class="text-xs leading-relaxed m-0 flex-1 min-w-[16rem]">{{ __('m11.states.conflict_text') }}</p>
                    <button type="button" class="sf-btn sf-btn-secondary" @click="diff = !diff" :aria-expanded="diff">{{ __('m11.states.show_diff') }}</button>
                    <a class="sf-btn sf-btn-primary" href="{{ route('settings.index', ['tab' => $page]) }}">{{ __('m11.states.reload') }}</a>
                </div>
                <div x-show="diff" x-cloak class="mt-3">
                    <table class="sf-table w-full text-xs">
                        <thead><tr><th></th><th>{{ __('m11.states.theirs') }}</th><th>{{ __('m11.states.mine') }}</th></tr></thead>
                        <tbody>
                        @foreach ($conflict['conflicts'] as $key => $pair)
                            <tr>
                                <td class="font-medium">{{ $pages->label($key) }}</td>
                                <td class="bidi-ltr">{{ is_array($pair['theirs']) ? json_encode($pair['theirs'], JSON_UNESCAPED_UNICODE) : var_export($pair['theirs'], true) }}</td>
                                <td class="bidi-ltr">{{ is_array($pair['mine']) ? json_encode($pair['mine'], JSON_UNESCAPED_UNICODE) : var_export($pair['mine'], true) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <form method="POST" action="{{ route('settings.pages.update', $page) }}" class="mt-3 flex justify-end">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="force" value="1">
                        @foreach ($conflict['input'] as $key => $value)
                            @if (is_array($value))
                                @foreach ($value as $k2 => $v2)
                                    @if (is_array($v2))
                                        @foreach ($v2 as $k3 => $v3)
                                            <input type="hidden" name="{{ $key }}[{{ $k2 }}][{{ $k3 }}]" value="{{ $v3 }}">
                                        @endforeach
                                    @else
                                        <input type="hidden" name="{{ $key }}[{{ is_int($k2) ? '' : $k2 }}]" value="{{ $v2 }}">
                                    @endif
                                @endforeach
                            @else
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        <button class="sf-btn sf-btn-secondary">{{ __('m11.states.keep_mine') }}</button>
                    </form>
                </div>
            </section>
        @endif

        @if ($errors->has('settings_form'))
            <div class="rounded-xl bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-700" role="alert">{{ $errors->first('settings_form') }}</div>
        @endif

        @if (! $canManage)
            <section class="sf-card m11-empty" aria-labelledby="m11-perm-title">
                <x-icon name="lock" class="w-5 h-5 text-muted" />
                <h3 id="m11-perm-title">{{ $permTitle }}</h3>
                <p>{{ $permText }}</p>
                <p class="text-[11px]">{{ __('messages.settings.view_only_hint') }}</p>
            </section>
        @endif

        @unless ($permOnly)
            {{-- «لا توجد بيانات بعد» حالة بديلة في التصميم (isEmpty بدل isData)، فلا تُعرض فوق التخطيط.
                 شاشات الصفوف تبقى بصفوفها وشارة «افتراضي — غير معتمد» لأن أزرار التعديل هي طريق الضبط؛
                 والاستيراد يعرض حالته الفارغة داخل بطاقته. البطاقة المستقلة للهيكل فقط حين لا فروع. --}}
            @if ($isEmpty && $page === 'structure')
                <section class="sf-card m11-empty" aria-labelledby="m11-empty-title">
                    <x-icon name="document" class="w-5 h-5 text-muted" />
                    <h3 id="m11-empty-title">{{ $emptyTitle }}</h3>
                    <p>{{ $emptyText }}</p>
                </section>
            @endif

            @include('settings.pages.'.$page)
        @endunless
    </div>
</x-app-layout>
