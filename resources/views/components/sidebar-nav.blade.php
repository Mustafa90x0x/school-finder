@props(['active' => null])

@php
$groups = \App\Support\ModuleCatalog::groups();
$modules = \App\Support\ModuleCatalog::all();
@endphp

<div class="flex items-center gap-2.5 px-4 h-16 border-b border-line shrink-0">
    <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-primary-600 text-white font-display font-bold text-xs tracking-tight bidi-ltr">
        {{ config('schoolfinder.brand.short') }}
    </div>
    <div class="min-w-0">
        <div class="text-sm font-semibold font-display leading-tight truncate">{{ config('schoolfinder.brand.name_ar') }}</div>
        <div class="text-[10px] text-muted bidi-ltr leading-tight">{{ config('schoolfinder.brand.fullname') }}</div>
    </div>
</div>

<nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5" aria-label="{{ __('messages.sidebar.sections') }}">
    @foreach ($groups as $groupKey => $groupLabel)
        @php
            $groupModules = \App\Support\ModuleCatalog::modulesByGroup($groupKey);
        @endphp
        <div>
            <div class="px-3 mb-1.5 sf-section-label">{{ $groupLabel }}</div>
            <ul class="space-y-0.5">
                @foreach ($groupModules as $code => $module)
                    @php
                        $isActive = $active === $code;
                    @endphp
                    <li>
                        <a
                            href="{{ route($module['route']) }}"
                            class="sf-nav-link group {{ $isActive ? 'sf-nav-link-active' : '' }}"
                            @if ($isActive) aria-current="page" @endif
                            title="{{ $code }}"
                        >
                            <x-icon :name="$module['icon'] ?? 'grid'" class="w-5 h-5 shrink-0 transition-transform group-hover:scale-105" />
                            <span class="truncate">{{ __('messages.module.' . $code) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>

<div class="border-t border-line p-3 shrink-0">
    <div class="flex items-center gap-2.5 px-2 py-1.5">
        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700 font-semibold text-sm">
            {{ mb_substr(auth()->user()->name ?? '؟', 0, 1) }}
        </div>
        <div class="min-w-0 flex-1">
            <div class="text-xs font-semibold truncate">{{ auth()->user()->name ?? '' }}</div>
            <div class="text-[10px] text-muted bidi-ltr truncate">{{ auth()->user()->email ?? '' }}</div>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.auth.logout') }}" aria-label="{{ __('messages.auth.logout') }}">
                <x-icon name="logout" class="w-4 h-4" />
            </button>
        </form>
    </div>
</div>