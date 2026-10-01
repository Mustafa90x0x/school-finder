<x-card :title="__('messages.subscription.tabs.plans')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-muted">{{ __('messages.subscription.plans_hint') }}</p>
        <button type="button" x-data @click="$dispatch('sf-open-subscription-plan-add')" class="sf-btn sf-btn-primary sf-btn-sm">
            <x-icon name="plus" class="w-4 h-4" />
            {{ __('messages.subscription.plan_new') }}
        </button>
    </div>

    @if ($errors->has('plan_form'))
        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('plan_form') }}</div>
    @endif

    @if ($plans->isEmpty())
        <x-state-empty icon="card" :hint="__('messages.subscription.no_plans')" />
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach ($plans as $plan)
                <div class="rounded-xl border border-[#E3DFD6] p-4 space-y-3 @if ($plan->is_current) ring-2 ring-teal-500/40 border-teal-300 @endif">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold font-display text-ink flex items-center gap-2">
                                {{ $plan->name }}
                                @if ($plan->is_global)
                                    <span class="sf-badge badge-gray">{{ __('messages.subscription.system_plan') }}</span>
                                @else
                                    <span class="sf-badge badge-purple">{{ __('messages.subscription.custom_plan') }}</span>
                                @endif
                                @if ($plan->is_current)
                                    <span class="sf-badge badge-teal">{{ __('messages.subscription.current_plan_badge') }}</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-muted bidi-ltr mt-0.5">{{ $plan->key }}</div>
                        </div>
                        <span class="text-sm font-bold text-ink bidi-ltr">{{ Number::format((float) $plan->price_monthly, 0) . ' ' . $plan->currency }}</span>
                    </div>

                    <p class="text-xs text-muted min-h-[1.25rem]">{{ $plan->description ?? '—' }}</p>

                    <div class="text-[11px] text-muted bidi-ltr">
                        {{ __('messages.subscription.col_monthly') }}: {{ Number::format((float) $plan->price_monthly, 0) }}
                        · {{ __('messages.subscription.col_annual') }}: {{ Number::format((float) $plan->price_annual, 0) }}
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        @foreach (['users', 'branches', 'leads', 'visits', 'applications', 'seats', 'campaigns'] as $limitKey)
                            @php $value = $plan->{'max_' . $limitKey}; @endphp
                            <span class="inline-flex items-center gap-1 rounded-lg border border-[#E3DFD6] px-2 py-1 text-[11px] text-ink">
                                {{ __('messages.subscription.usage_labels.' . $limitKey) }}:
                                <span class="font-semibold">{{ $value === null ? __('messages.subscription.unlimited') : Number::format((int) $value) }}</span>
                            </span>
                        @endforeach
                        @if ($plan->storage_mb)
                            <span class="inline-flex items-center gap-1 rounded-lg border border-[#E3DFD6] px-2 py-1 text-[11px] text-ink">
                                {{ __('messages.subscription.storage_label') }}: <span class="font-semibold">{{ $plan->storage_mb }}</span>
                            </span>
                        @endif
                    </div>

                    @if ($plan->features)
                        <ul class="text-xs text-ink space-y-1">
                            @foreach ($plan->features as $feature)
                                <li class="flex items-start gap-2"><x-icon name="check" class="w-4 h-4 text-teal-600 shrink-0 mt-0.5" />{{ $feature }}</li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        @if ($plan->is_current)
                            <a href="{{ route('subscription.index', ['tab' => 'subscribe']) }}" class="sf-btn sf-btn-secondary sf-btn-sm">
                                <x-icon name="edit" class="w-4 h-4" />
                                {{ __('messages.subscription.change_plan') }}
                            </a>
                        @elseif ($plan->is_active)
                            <a href="{{ route('subscription.index', ['tab' => 'subscribe']) }}" class="sf-btn sf-btn-primary sf-btn-sm">
                                <x-icon name="spark" class="w-4 h-4" />
                                {{ __('messages.subscription.subscribe_now') }}
                            </a>
                        @endif

                        @unless ($plan->is_global)
                            <button type="button" x-data @click="$dispatch('sf-open-subscription-plan-edit-{{ $plan->id }}')" class="sf-btn sf-btn-secondary sf-btn-sm">
                                <x-icon name="edit" class="w-4 h-4" />
                            </button>
                            <form method="POST" action="{{ route('subscription.plans.destroy', $plan) }}" onsubmit="return confirm('{{ __('messages.subscription.plan_deleted_toast') }}؟')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.subscription.plan_deleted_toast') }}">
                                    <x-icon name="x" class="w-4 h-4" />
                                </button>
                            </form>
                        @endunless
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</x-card>

{{-- خطة جديدة --}}
<x-modal name="sf-subscription-plan-add" maxWidth="xl">
    <form method="POST" action="{{ route('subscription.plans.store') }}" class="p-6 space-y-4">
        @csrf
        <div class="text-lg font-bold font-display text-ink">{{ __('messages.subscription.plan_new') }}</div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <x-input-label>{{ __('messages.subscription.col_name') }} <span class="text-red-500">*</span></x-input-label>
                <x-text-input name="name" class="w-full" value="{{ old('name') }}" required autocomplete="off" />
            </div>
            <div>
                <x-input-label>Key</x-input-label>
                <x-text-input name="key" class="w-full bidi-ltr" value="{{ old('key') }}" placeholder="custom-plan" autocomplete="off" />
            </div>
            <div class="md:col-span-2">
                <x-input-label>{{ __('messages.subscription.col_description') }}</x-input-label>
                <x-text-input name="description" class="w-full" value="{{ old('description') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>{{ __('messages.subscription.col_monthly') }}</x-input-label>
                <x-text-input name="price_monthly" type="number" step="0.01" class="w-full bidi-ltr" value="{{ old('price_monthly') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>{{ __('messages.subscription.col_annual') }}</x-input-label>
                <x-text-input name="price_annual" type="number" step="0.01" class="w-full bidi-ltr" value="{{ old('price_annual') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>{{ __('messages.subscription.col_currency') }}</x-input-label>
                <select name="currency" class="sf-input w-full bidi-ltr">
                    @foreach ($currencies as $currency)
                        <option value="{{ $currency }}" @selected(old('currency', $orgCurrency) === $currency)>
                            {{ $currency }} — {{ \App\Services\CurrencyService::name($currency) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label>max_users</x-input-label>
                <x-text-input name="max_users" type="number" class="w-full bidi-ltr" value="{{ old('max_users') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>max_branches</x-input-label>
                <x-text-input name="max_branches" type="number" class="w-full bidi-ltr" value="{{ old('max_branches') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>max_leads</x-input-label>
                <x-text-input name="max_leads" type="number" class="w-full bidi-ltr" value="{{ old('max_leads') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>max_visits</x-input-label>
                <x-text-input name="max_visits" type="number" class="w-full bidi-ltr" value="{{ old('max_visits') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>max_applications</x-input-label>
                <x-text-input name="max_applications" type="number" class="w-full bidi-ltr" value="{{ old('max_applications') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>max_seats</x-input-label>
                <x-text-input name="max_seats" type="number" class="w-full bidi-ltr" value="{{ old('max_seats') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>max_campaigns</x-input-label>
                <x-text-input name="max_campaigns" type="number" class="w-full bidi-ltr" value="{{ old('max_campaigns') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>{{ __('messages.subscription.storage_label') }}</x-input-label>
                <x-text-input name="storage_mb" class="w-full bidi-ltr" value="{{ old('storage_mb') }}" placeholder="10 GB" autocomplete="off" />
            </div>
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="show = false">{{ __('messages.common.cancel') }}</button>
            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                <x-icon name="check" class="w-4 h-4" />
                {{ __('messages.common.save') }}
            </button>
        </div>
    </form>
</x-modal>

@foreach ($plans->where('is_global', false) as $plan)
    <x-modal name="sf-subscription-plan-edit-{{ $plan->id }}" maxWidth="lg">
        <form method="POST" action="{{ route('subscription.plans.update', $plan) }}" class="p-6 space-y-4">
            @csrf
            @method('PATCH')
            <div class="text-lg font-bold font-display text-ink">{{ __('messages.subscription.plans_title') }} · {{ $plan->name }}</div>
            <div>
                <x-input-label>{{ __('messages.subscription.col_name') }} <span class="text-red-500">*</span></x-input-label>
                <x-text-input name="name" class="w-full" value="{{ $plan->name }}" required autocomplete="off" />
            </div>
            <div>
                <x-input-label>{{ __('messages.subscription.col_description') }}</x-input-label>
                <x-text-input name="description" class="w-full" value="{{ $plan->description }}" autocomplete="off" />
            </div>
            <div class="grid grid-cols-3 gap-4">
                <div>
                    <x-input-label>{{ __('messages.subscription.col_monthly') }}</x-input-label>
                    <x-text-input name="price_monthly" type="number" step="0.01" class="w-full bidi-ltr" value="{{ $plan->price_monthly }}" autocomplete="off" />
                </div>
                <div>
                    <x-input-label>{{ __('messages.subscription.col_annual') }}</x-input-label>
                    <x-text-input name="price_annual" type="number" step="0.01" class="w-full bidi-ltr" value="{{ $plan->price_annual }}" autocomplete="off" />
                </div>
                <div>
                    <x-input-label>{{ __('messages.subscription.col_status') }}</x-input-label>
                    <select name="is_active" class="sf-input w-full">
                        <option value="1" @selected((bool) $plan->is_active)>Active</option>
                        <option value="0" @selected(! $plan->is_active)>Inactive</option>
                    </select>
                </div>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="show = false">{{ __('messages.common.cancel') }}</button>
                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                    <x-icon name="check" class="w-4 h-4" />
                    {{ __('messages.common.save') }}
                </button>
            </div>
        </form>
    </x-modal>
@endforeach