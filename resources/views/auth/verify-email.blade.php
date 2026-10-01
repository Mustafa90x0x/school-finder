<x-guest-layout>
    <div class="sf-card overflow-hidden">
        <div class="p-6 sm:p-8">
            <div class="mb-4 flex items-start gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700">
                    <x-icon name="mail" class="w-5 h-5" />
                </div>
                <div>
                    <h1 class="text-base font-semibold font-display">{{ __('messages.auth.verify_title') }}</h1>
                    <p class="text-xs text-muted mt-1">{{ __('messages.auth.verify_hint') }}</p>
                </div>
            </div>

            @if (session('status') == 'verification-link-sent')
                <div class="mb-4 sf-badge badge-green">
                    <span class="sf-dot"></span>
                    {{ __('messages.auth.verify_resent') }}
                </div>
            @endif

            <div class="mt-4 flex flex-col sm:flex-row items-stretch gap-3">
                <form method="POST" action="{{ route('verification.send') }}" class="flex-1">
                    @csrf
                    <x-primary-button class="w-full justify-center">
                        {{ __('messages.auth.verify_resend') }}
                    </x-primary-button>
                </form>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="sf-btn sf-btn-secondary w-full justify-center">
                        {{ __('messages.auth.logout') }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</x-guest-layout>