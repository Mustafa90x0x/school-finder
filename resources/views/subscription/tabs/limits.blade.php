{{--
    M10 S02 الاستخدام والحدود (ص 58). صفوف للمزايا التي لها حد في تعريف الخطة فقط (max_* غير فارغ)،
    والأرقام من BillingService::usage() — المصدر نفسه لتنبيه الحد في الواجهة البرمجية.
--}}
@php
    $sub = $usageData['subscription'];
    $plan = $usageData['plan'];
@endphp
<div class="flex flex-col xl:flex-row gap-5 items-start pt-5">
    <div class="flex-1 min-w-0 w-full">
        <section class="sf-card overflow-hidden" aria-labelledby="m10-usage-h">
            <div class="px-5 pt-5 pb-4">
                <h2 id="m10-usage-h" class="font-display text-[17px] font-semibold">{{ __('m09m10.usage.title') }}</h2>
                <p class="text-xs text-muted mt-1">
                    @if ($sub?->started_at && $sub?->renews_at)
                        {{ __('m09m10.usage.subtitle', ['from' => $sub->started_at->translatedFormat('j F'), 'to' => $sub->renews_at->translatedFormat('j F')]) }}
                    @else
                        {{ __('m09m10.usage.subtitle_no_period') }}
                    @endif
                </p>
            </div>
            <x-m09m10.strip>{{ __('m09m10.usage.strip') }}</x-m09m10.strip>
            @if ($limitRows->isEmpty())
                <x-state-empty icon="chart" :title="__('m09m10.usage.empty_title')" :hint="__('m09m10.usage.empty_hint')" />
            @else
                <ul class="px-5 py-2">
                    @foreach ($limitRows as $row)
                        @php
                            $pct = $row['limit'] > 0 ? min(100, round($row['used'] / $row['limit'] * 100)) : 100;
                            $tone = $row['over'] ? 'bg-red-500' : (($row['ratio'] ?? 0) >= $threshold ? 'bg-amber-500' : 'bg-primary-600');
                        @endphp
                        <li class="py-3 border-b border-[#EEEBE4] last:border-b-0">
                            <div class="flex flex-wrap items-center justify-between gap-2 text-[13px]">
                                <span class="font-semibold">{{ __('messages.subscription.usage_labels.'.$row['key']) }}</span>
                                <span class="text-muted">
                                    {{ __('m09m10.usage.row', ['used' => Number::format($row['used']), 'limit' => Number::format($row['limit'])]) }} · {{ $pct }}٪
                                    @if ($row['over'])<span class="sf-badge badge-red ms-1">{{ __('m09m10.usage.over') }}</span>@elseif (($row['ratio'] ?? 0) >= $threshold)<span class="sf-badge badge-amber ms-1">{{ __('m09m10.usage.near') }}</span>@endif
                                </span>
                            </div>
                            <div class="mt-2 h-2 rounded-full bg-[#EEEBE4] overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-label="{{ __('messages.subscription.usage_labels.'.$row['key']) }}">
                                <div class="h-full rounded-full {{ $tone }}" style="width: {{ $pct }}%"></div>
                            </div>
                            @if ($row['key'] === 'users')
                                <p class="mt-1.5 text-[11px] text-muted">{{ __('m09m10.usage.users_note', ['active' => $activeUsers]) }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($unlimited->isNotEmpty() || $plan?->storage_mb)
                    <div class="px-5 pb-4 text-[11px] text-muted space-y-1">
                        @if ($unlimited->isNotEmpty())
                            <p>{{ __('m09m10.usage.unlimited_note', ['items' => $unlimited->map(fn ($k) => __('messages.subscription.usage_labels.'.$k))->implode('، ')]) }}</p>
                        @endif
                        @if ($plan?->storage_mb)
                            <p>{{ __('m09m10.usage.storage_note', ['value' => \App\Support\M09M10\Display::storage($plan->storage_mb)]) }}</p>
                        @endif
                    </div>
                @endif
            @endif
        </section>
    </div>

    <aside class="w-full xl:w-[340px] shrink-0 flex flex-col gap-4" aria-label="{{ __('m09m10.common.rules') }}">
        <x-m09m10.side-card :title="__('m09m10.usage.side.reach_title')">
            <x-m09m10.kv :k="__('m09m10.usage.side.before')">{{ __('m09m10.usage.side.before_v', ['pct' => (int) round($threshold * 100)]) }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.usage.side.at')" :muted="true">{{ __('m09m10.usage.side.at_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.usage.side.saved')">{{ __('m09m10.usage.side.saved_v') }}</x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.usage.side.reach_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.usage.side.nearest_title')">
            @forelse ($nearest as $n)
                <x-m09m10.kv :k="__('messages.subscription.usage_labels.'.$n['key'])">{{ __('m09m10.usage.row', ['used' => Number::format($n['used']), 'limit' => Number::format($n['limit'])]) }} · {{ (int) round(($n['ratio'] ?? 0) * 100) }}٪</x-m09m10.kv>
            @empty
                <x-m09m10.note>{{ __('m09m10.usage.side.nearest_none') }}</x-m09m10.note>
            @endforelse
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.usage.side.change_title')">
            <x-m09m10.note>{{ __('m09m10.usage.side.change_note') }}</x-m09m10.note>
            <a href="{{ route('subscription.index', ['tab' => 'plans']) }}" class="mt-2 inline-flex text-xs font-semibold text-primary-700 hover:underline">{{ __('m09m10.usage.side.change_link') }} ←</a>
        </x-m09m10.side-card>
    </aside>
</div>
