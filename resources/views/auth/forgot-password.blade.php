<x-guest-layout>
    <div class="sf-card overflow-hidden">
        <div class="p-6 sm:p-8">
            <div class="mb-6">
                <h1 class="text-lg font-semibold font-display">{{ __('messages.auth.forgot_password') }}</h1>
                <p class="text-xs text-muted mt-1">{{ __('messages.auth.forgot_hint') }}</p>
            </div>

            <x-auth-session-status class="mb-4" :status="session('status')" />

            <form method="POST" action="{{ route('password.email') }}">
                @csrf

                <div>
                    <x-input-label for="email" :value="__('messages.auth.email')" />
                    <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus />
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>

                <div class="mt-6">
                    <x-primary-button class="w-full justify-center">
                        {{ __('messages.auth.send_reset_link') }}
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>
</x-guest-layout>