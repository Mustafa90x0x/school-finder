<x-guest-layout>
    <div class="sf-card overflow-hidden">
        <div class="p-6 sm:p-8">
            <div class="mb-6">
                <h1 class="text-lg font-semibold font-display">{{ __('messages.auth.login_title') }}</h1>
                <p class="text-xs text-muted mt-1">{{ __('messages.auth.login_subtitle') }}</p>
            </div>

            <x-auth-session-status class="mb-4" :status="session('status')" />

            <form method="POST" action="{{ route('login') }}">
                @csrf

                <div>
                    <x-input-label for="email" :value="__('messages.auth.email')" />
                    <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>

                <div class="mt-4">
                    <div class="flex items-center justify-between">
                        <x-input-label for="password" :value="__('messages.auth.password')" />
                        @if (Route::has('password.request'))
                            <a class="text-xs text-primary-700 hover:text-primary-600 underline underline-offset-2" href="{{ route('password.request') }}">
                                {{ __('messages.auth.forgot_password') }}
                            </a>
                        @endif
                    </div>

                    <x-text-input id="password" class="block mt-1 w-full"
                                    type="password"
                                    name="password"
                                    required autocomplete="current-password" />

                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>

                <div class="block mt-4">
                    <label for="remember_me" class="inline-flex items-center gap-2 text-sm text-muted cursor-pointer">
                        <input id="remember_me" type="checkbox" class="rounded border-line text-primary-600 focus:ring-primary-400 h-4 w-4" name="remember">
                        <span>{{ __('messages.auth.remember_me') }}</span>
                    </label>
                </div>

                <div class="mt-6">
                    <x-primary-button class="w-full justify-center">
                        {{ __('messages.auth.login_btn') }}
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>

    <div class="mt-4 flex items-center justify-center gap-2 text-center">
        <span class="inline-flex items-center gap-1.5 sf-badge badge-teal">
            <span class="sf-dot"></span>
            {{ __('messages.auth.demo_hint') }}
        </span>
    </div>
</x-guest-layout>