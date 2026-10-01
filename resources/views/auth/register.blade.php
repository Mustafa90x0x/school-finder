<x-guest-layout>
    <div class="sf-card overflow-hidden">
        <div class="p-6 sm:p-8">
            <div class="mb-6">
                <h1 class="text-lg font-semibold font-display">{{ __('messages.auth.register_title') }}</h1>
                <p class="text-xs text-muted mt-1">{{ __('messages.auth.login_subtitle') }}</p>
            </div>

            <form method="POST" action="{{ route('register') }}">
                @csrf

                <div>
                    <x-input-label for="name" :value="__('messages.auth.name')" />
                    <x-text-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>

                <div class="mt-4">
                    <x-input-label for="email" :value="__('messages.auth.email')" />
                    <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autocomplete="username" />
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>

                <div class="mt-4">
                    <x-input-label for="password" :value="__('messages.auth.password')" />
                    <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="new-password" />
                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>

                <div class="mt-4">
                    <x-input-label for="password_confirmation" :value="__('messages.auth.confirm_password')" />
                    <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
                    <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
                </div>

                <div class="mt-6 space-y-3">
                    <x-primary-button class="w-full justify-center">
                        {{ __('messages.auth.register_btn') }}
                    </x-primary-button>

                    <a class="block text-center text-xs text-muted hover:text-primary-700 underline underline-offset-2" href="{{ route('login') }}">
                        {{ __('messages.auth.already_registered') }}
                    </a>
                </div>
            </form>
        </div>
    </div>
</x-guest-layout>