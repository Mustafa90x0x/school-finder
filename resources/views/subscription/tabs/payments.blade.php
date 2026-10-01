<x-card :title="__('messages.subscription.tabs.payments')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-muted">{{ __('messages.subscription.payments_hint') }}</p>
        <button type="button" x-data @click="$dispatch('sf-open-subscription-method-add')" class="sf-btn sf-btn-primary sf-btn-sm">
            <x-icon name="plus" class="w-4 h-4" />
            {{ __('messages.subscription.add_method') }}
        </button>
    </div>

    @if ($errors->has('method_form'))
        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('method_form') }}</div>
    @endif

    @if ($methods->isEmpty())
        <x-state-empty icon="card" :hint="__('messages.subscription.no_methods')" />
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach ($methods as $method)
                <div class="rounded-xl border border-[#E3DFD6] p-4 space-y-3 @if ($method->is_default) ring-2 ring-teal-500/40 border-teal-300 @endif">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-3">
                            <x-icon name="card" class="w-7 h-7 text-teal-600" />
                            <div>
                                <div class="font-semibold font-display text-ink">
                                    {{ $method->label ?? __('messages.subscription.providers.' . $method->provider) }}
                                </div>
                                <div class="text-[11px] text-muted bidi-ltr">{{ $method->masked ?? $method->provider }}</div>
                            </div>
                        </div>
                        @if ($method->is_default)
                            <span class="sf-badge badge-teal">{{ __('messages.subscription.col_default') }}</span>
                        @endif
                    </div>

                    <div class="text-[11px] text-muted">{{ __('messages.subscription.providers.' . $method->provider) }}
                        <span class="sf-badge badge-gray bidi-ltr">{{ $method->currency }} · {{ \App\Services\CurrencyService::symbol($method->currency) }}</span>
                    </div>
                    @if ($method->holder_name)
                        <div class="text-xs text-ink">{{ $method->holder_name }}</div>
                    @endif

                    <div class="flex flex-wrap items-center gap-2">
                        @unless ($method->is_default)
                            <form method="POST" action="{{ route('subscription.methods.default', $method) }}">
                                @csrf
                                <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">
                                    <x-icon name="check" class="w-4 h-4" />
                                    {{ __('messages.subscription.set_default') }}
                                </button>
                            </form>
                        @endunless
                        <form method="POST" action="{{ route('subscription.methods.destroy', $method) }}" onsubmit="return confirm('{{ __('messages.subscription.method_removed_toast') }}؟')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm">
                                <x-icon name="x" class="w-4 h-4" />
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</x-card>

{{-- إضافة وسيلة دفع --}}
<x-modal name="sf-subscription-method-add" maxWidth="lg">
    <form method="POST" action="{{ route('subscription.methods.store') }}" class="p-6 space-y-4">
        @csrf
        <div class="text-lg font-bold font-display text-ink">{{ __('messages.subscription.add_method') }}</div>
        <div>
            <x-input-label>{{ __('messages.subscription.col_provider') }} <span class="text-red-500">*</span></x-input-label>
            <select name="provider" class="sf-input w-full" required>
                @foreach ($providers as $provider)
                    <option value="{{ $provider }}" @selected(old('provider') === $provider)>
                        {{ __('messages.subscription.providers.' . $provider) }}
                    </option>
                @endforeach
            </select>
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
            <x-input-label>{{ __('messages.subscription.col_provider') }} (Label)</x-input-label>
            <x-text-input name="label" class="w-full" value="{{ old('label') }}" autocomplete="off" />
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <x-input-label>{{ __('messages.subscription.col_holder') }}</x-input-label>
                <x-text-input name="holder_name" class="w-full" value="{{ old('holder_name') }}" autocomplete="off" />
            </div>
            <div>
                <x-input-label>{{ __('messages.subscription.col_number') }} (Masked)</x-input-label>
                <x-text-input name="masked" class="w-full bidi-ltr" value="{{ old('masked') }}" placeholder="•••• 4242" autocomplete="off" />
            </div>
        </div>
        <label class="flex items-center gap-2 cursor-pointer select-none">
            <input type="checkbox" name="is_default" value="1" class="rounded border-[#E3DFD6] text-teal-600 focus:ring-teal-500" @checked(old('is_default') ?? $methods->isEmpty()) />
            <span class="text-sm text-ink">{{ __('messages.subscription.set_default') }}</span>
        </label>
        <div class="flex justify-end gap-2">
            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="show = false">{{ __('messages.common.cancel') }}</button>
            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                <x-icon name="check" class="w-4 h-4" />
                {{ __('messages.common.save') }}
            </button>
        </div>
    </form>
</x-modal>