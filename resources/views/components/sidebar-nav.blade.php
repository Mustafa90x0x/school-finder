@props(['active' => null, 'mobile' => false])

@php
use App\Support\ModuleCatalog;
use App\Support\PanelContext;

$groups = ModuleCatalog::groups();
$navActive = ModuleCatalog::navCode($active);
$orgName = PanelContext::organizationName();
$scoped = PanelContext::scopedBranches();
$scopeLabel = PanelContext::branchScopeLabel();
@endphp

{{-- العلامة: مربع SF + «School Finder» + «لوحة المؤسسة» (المرجع البصري) --}}
<div class="flex items-center gap-3 px-5 pt-5 pb-4 shrink-0">
    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-ink text-white font-display font-bold text-sm bidi-ltr" aria-hidden="true">
        {{ config('schoolfinder.brand.short') }}
    </div>
    <div class="min-w-0">
        <div class="text-[15px] font-bold font-display leading-tight truncate bidi-ltr">{{ config('schoolfinder.brand.fullname') }}</div>
        <div class="text-xs text-muted leading-tight mt-0.5">{{ config('schoolfinder.brand.name_ar') }}</div>
    </div>
</div>

{{-- بطاقة المؤسسة ونطاق الفروع. القائمة نفسها لا تتغير بالفرع؛ البطاقة تعرض النطاق فقط. --}}
<div class="px-4 pb-3 shrink-0" x-data="{ open: false }" @keydown.escape.window="open = false">
    <button
        type="button"
        class="sf-org-switch"
        x-on:click="open = !open"
        :aria-expanded="open.toString()"
        aria-controls="sf-org-scope"
    >
        <span class="min-w-0 text-start">
            <span class="block text-sm font-semibold truncate">{{ $orgName ?? '[' . __('messages.shell.org_name') . ']' }}</span>
            <span class="block text-xs text-muted truncate mt-0.5">{{ $scopeLabel }}</span>
        </span>
        <x-icon name="chevron-down" class="w-4 h-4 text-muted shrink-0 transition-transform" ::class="open && 'rotate-180'" />
    </button>
    <div id="sf-org-scope" x-cloak x-show="open" x-transition.opacity class="mt-1.5 sf-card p-2 text-xs" x-on:click.outside="open = false">
        <div class="px-2 pt-1 pb-1.5 sf-section-label">{{ __('messages.shell.branch_scope') }}</div>
        @if ($scoped === null)
            <p class="px-2 pb-1.5 text-muted">{{ __('messages.shell.all_branches_hint') }}</p>
        @elseif ($scoped->isEmpty())
            <p class="px-2 pb-1.5 text-muted">{{ __('messages.shell.no_branches_hint') }}</p>
        @else
            <ul class="space-y-0.5">
                @foreach ($scoped as $branch)
                    <li class="px-2 py-1 rounded-md text-ink">{{ $branch->name }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</div>

{{--
    القائمة الرئيسية: ثابتة، ثلاث مجموعات، أحد عشر بنداً (M12 داخل الإعدادات — لوحة التصميم)، ولا يُحذف منها شيء بالدور.
    ما لا يملكه المستخدم يبقى ظاهراً ويفتح شاشة «نقص صلاحية».
    رموز M01…M12 aria-hidden حتى لا ينطقها قارئ الشاشة ملتصقة بالاسم.
--}}
<nav class="flex-1 overflow-y-auto px-4 pb-4 space-y-5" aria-label="{{ __('messages.sidebar.sections') }}">
    @foreach ($groups as $groupKey => $groupLabel)
        <div>
            <div class="px-3 mb-1.5 sf-section-label">{{ $groupLabel }}</div>
            <ul class="space-y-0.5">
                @foreach (ModuleCatalog::navModulesByGroup($groupKey) as $code => $module)
                    @php($isActive = $navActive === $code)
                    <li>
                        <a
                            href="{{ route($module['route']) }}"
                            class="sf-nav-link {{ $isActive ? 'sf-nav-link-active' : '' }}"
                            @if ($isActive) aria-current="page" @endif
                        >
                            <span class="truncate">{{ __('messages.module.' . $code) }}</span>
                            @if ($mobile && empty($module['mobile']))
                                <span class="sf-desktop-tag">{{ __('messages.module.desktop_only') }}</span>
                            @endif
                            <span class="sf-nav-code" aria-hidden="true">{{ $code }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>

<div class="px-4 py-4 shrink-0">
    @if (config('schoolfinder.support_url'))
        <a href="{{ config('schoolfinder.support_url') }}" class="sf-nav-link text-xs" target="_blank" rel="noopener">
            {{ __('messages.shell.help') }}
        </a>
    @else
        <button
            type="button"
            class="sf-nav-link w-full text-xs"
            x-data
            @click="window.dispatchEvent(new CustomEvent('sf-toast', { detail: { message: @js(__('messages.shell.help_pending')), type: 'info' } }))"
        >
            {{ __('messages.shell.help') }}
        </button>
    @endif
</div>
