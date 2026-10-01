<x-guest-layout>
    <div class="sf-card overflow-hidden">
        <div class="p-6 sm:p-8">
            <div class="mb-4 flex items-start gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700">
                    <x-icon name="shield" class="w-5 h-5" />
                </div>
                <div>
                    <h1 class="text-base font-semibold font-display">{{ __('messages.auth.secure_title') }}</h1>
                    <p class="text-xs text-muted mt-1">{{ __('messages.auth.secure_hint') }}</p>
                </div>
            </div>

            <form method="POST" action="{{ route('password.confirm') }}">
                @csrf

                <div>
                    <x-input-label for="password" :value="__('messages.auth.password')" />
                    <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="current-password" />
                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>

                <div class="mt-6">
                    <x-primary-button class="w-full justify-center">
                        {{ __('messages.common.confirm') }}
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>
</x-guest-layout>