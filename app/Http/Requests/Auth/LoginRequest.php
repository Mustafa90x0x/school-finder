<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        /*
         * S-0: الحساب المعطّل (users.is_active = false) لا يدخل اللوحة.
         * attemptWhen يقيّم الشرط بعد صحة كلمة المرور فقط، فحالة الحساب
         * لا تُفصح لمن لا يعرف كلمة المرور — المسلك نفسه في /api/v1/auth/login.
         */
        $inactive = false;

        $authenticated = Auth::attemptWhen(
            $this->only('email', 'password'),
            function ($user) use (&$inactive): bool {
                $inactive = ! (bool) $user->is_active;

                return ! $inactive;
            },
            $this->boolean('remember'),
        );

        if (! $authenticated) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => $inactive ? __('messages.auth.account_inactive') : trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), $this->maxAttempts())) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * M11 S12: «محاولات الدخول الفاشلة» — حد المؤسسة المعتمد (ip_lockout_attempts) لصاحب البريد،
     * وإلا 5 كما كان. قيمة غير معتمدة أو خارج 1…50 لا تغيّر السلوك.
     */
    public function maxAttempts(): int
    {
        $user = \App\Models\User::where('email', (string) $this->input('email'))->first();
        if (! $user || ! $user->organization) {
            return 5;
        }

        $value = (int) app(\App\Services\SettingService::class)->adoptedValue($user->organization, 'ip_lockout_attempts', 5);

        return $value >= 1 && $value <= 50 ? $value : 5;
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
