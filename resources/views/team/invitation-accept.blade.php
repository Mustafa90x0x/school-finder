{{-- قبول دعوة عضو (خارج جلسة الدخول) — M09 S01. --}}
<x-guest-layout>
    <div class="sf-card p-6">
        @if (! $invitation)
            <h1 class="text-lg font-bold font-display text-ink">{{ __('m09m10.invitations.invalid_title') }}</h1>
            <p class="mt-2 text-sm text-muted">{{ __('m09m10.invitations.invalid_hint') }}</p>
            <a href="{{ route('login') }}" class="sf-btn sf-btn-secondary mt-4">{{ __('messages.auth.login_title') }}</a>
        @else
            <h1 class="text-lg font-bold font-display text-ink">{{ __('m09m10.invitations.accept_title') }}</h1>
            <p class="mt-2 text-sm text-muted">{{ __('m09m10.invitations.accept_intro', ['org' => $organization?->name, 'role' => $invitation->role?->name]) }}</p>
            @error('token')<p class="mt-3 sf-error-text" role="alert">{{ $message }}</p>@enderror
            <form method="POST" action="{{ route('team.invitations.accept.store', $token) }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <span class="sf-label">{{ __('m09m10.invitations.accept_email') }}</span>
                    <div class="text-sm bidi-ltr text-right">{{ $invitation->email }}</div>
                </div>
                <x-form-field name="password" type="password" :label="__('m09m10.invitations.password')" required autocomplete="new-password" />
                <x-form-field name="password_confirmation" type="password" :label="__('m09m10.invitations.password_confirm')" required autocomplete="new-password" />
                <button type="submit" class="sf-btn sf-btn-primary w-full">{{ __('m09m10.invitations.accept_submit') }}</button>
            </form>
        @endif
    </div>
</x-guest-layout>
