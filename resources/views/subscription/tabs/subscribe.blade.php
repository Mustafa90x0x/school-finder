<x-card :title="__('messages.subscription.tabs.subscribe')">
    <div class="space-y-6">
        @if ($errors->has('plan_form'))
            <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700">{{ $errors->first('plan_form') }}</div>
        @endif

        @if ($subscription && $subscription->plan)
            {{-- الاشتراك الحالي --}}
            <div class="rounded-xl border border-[#E3DFD6] p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <x-icon name="card" class="w-8 h-8 text-teal-600" />
                        <div>
                            <div class="font-semibold font-display text-ink">{{ $subscription->plan->name }}</div>
                            <div class="text-[11px] text-muted bidi-ltr">{{ $subscription->plan->key }} · {{ Number::format((float) $subscription->plan->price_monthly, 0) }} {{ $subscription->plan->currency }}</div>
                        </div>
                    </div>
                    <span class="sf-badge {{ $subscription->status === 'active' ? 'badge-teal' : 'badge-amber' }}">
                        {{ __('messages.subscription.statuses.' . $subscription->status) }}
                    </span>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                    <div>
                        <div class="text-[11px] text-muted">{{ __('messages.subscription.col_period') }}</div>
                        <div class="font-semibold text-ink">{{ __('messages.subscription.periods.' . ($subscription->period ?? 'monthly')) }}</div>
                    </div>
                    <div>
                        <div class="text-[11px] text-muted">{{ __('messages.subscription.started_at_label') }}</div>
                        <div class="font-semibold text-ink bidi-ltr tabular-nums">{{ optional($subscription->started_at)->format('Y-m-d') }}</div>
                    </div>
                    <div>
                        <div class="text-[11px] text-muted">{{ __('messages.subscription.renews_at_label') }}</div>
                        <div class="font-semibold text-ink bidi-ltr tabular-nums">{{ optional($subscription->renews_at)->format('Y-m-d') }}</div>
                    </div>
                    <div>
                        <div class="text-[11px] text-muted">{{ __('messages.subscription.auto_renew') }}</div>
                        <div class="font-semibold text-ink">{{ $subscription->auto_renew ? __('messages.common.yes') : __('messages.common.no') }}</div>
                    </div>
                </div>
            </div>
        @else
            <x-state-empty icon="card" :hint="__('messages.subscription.subscribe_hint')" />
        @endif

        {{-- نموذج تغيير الخطة --}}
        <form method="POST" action="{{ route('subscription.change') }}" class="space-y-4 rounded-xl border border-[#E3DFD6] p-4">
            @csrf
            <div class="text-base font-bold font-display text-ink">
                {{ $subscription ? __('messages.subscription.change_plan') : __('messages.subscription.subscribe_now') }}
            </div>

            <div>
                <x-input-label>{{ __('messages.subscription.col_name') }} <span class="text-red-500">*</span></x-input-label>
                <select name="plan_id" class="sf-input w-full" required>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->id }}" @selected(old('plan_id', $subscription?->plan_id) == $plan->id)>
                            {{ $plan->name }} — {{ Number::format((float) $plan->price_monthly, 0) }} {{ $plan->currency }} — {{ $plan->is_global ? __('messages.subscription.system_plan') : __('messages.subscription.custom_plan') }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <x-input-label>{{ __('messages.subscription.col_period') }} <span class="text-red-500">*</span></x-input-label>
                    <select name="period" class="sf-input w-full" required>
                        @foreach (['monthly', 'annual'] as $period)
                            <option value="{{ $period }}" @selected(old('period', $subscription?->period ?? 'monthly') === $period)>
                                {{ __('messages.subscription.periods.' . $period) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <label class="flex items-center gap-2 pt-6 cursor-pointer select-none">
                    <input type="checkbox" name="auto_renew" value="1" class="rounded border-[#E3DFD6] text-teal-600 focus:ring-teal-500" @checked(old('auto_renew', $subscription?->auto_renew ?? true)) />
                    <span class="text-sm text-ink">{{ __('messages.subscription.auto_renew') }}</span>
                </label>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="sf-btn sf-btn-primary">
                    <x-icon name="check" class="w-4 h-4" />
                    {{ $subscription ? __('messages.subscription.change_plan') : __('messages.subscription.subscribe_now') }}
                </button>
            </div>
        </form>
    </div>
</x-card>