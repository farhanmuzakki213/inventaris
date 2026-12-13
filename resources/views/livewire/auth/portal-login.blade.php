<?php

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    public string $portal = '';

    public string $expectedRole = '';

    public string $portalTitle = '';

    public string $portalSubtitle = '';

    public string $portalBadge = '';

    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    public function mount(string $portal): void
    {
        $portalConfig = config("auth_portals.portals.{$portal}");

        if (! is_array($portalConfig)) {
            abort(404);
        }

        $this->portal = $portal;
        $this->expectedRole = $portalConfig['role'];
        $this->portalTitle = $portalConfig['title'];
        $this->portalSubtitle = $portalConfig['subtitle'];
        $this->portalBadge = $portalConfig['badge'];
    }

    /**
     * Handle an incoming authentication request for the selected role portal.
     */
    public function login(): void
    {
        $this->validate();

        $this->ensureIsNotRateLimited();

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $user = Auth::user();

        if (! $user?->is_active) {
            Auth::logout();
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('Akun Anda sedang dinonaktifkan. Silakan hubungi administrator.'),
            ]);
        }

        if (! $user->hasRole($this->expectedRole)) {
            Auth::logout();
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('Akun Anda tidak memiliki akses untuk portal login ini.'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        Session::regenerate();
        Session::put('auth_portal', $this->portal);

        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email).'|'.$this->portal.'|'.request()->ip());
    }
}; ?>

<div class="flex flex-col gap-6">
    <div class="flex justify-center">
        <flux:badge size="sm" color="zinc">{{ $portalBadge }}</flux:badge>
    </div>

    <x-auth-header :title="$portalTitle" :description="$portalSubtitle" />

    <!-- Session Status -->
    <x-auth-session-status class="text-center" :status="session('status')" />

    <form wire:submit="login" class="flex flex-col gap-6">
        <!-- Email Address -->
        <flux:input
            wire:model="email"
            label="{{ __('Email address') }}"
            type="email"
            name="email"
            required
            autofocus
            autocomplete="email"
            placeholder="email@event.test"
        />

        <!-- Password -->
        <div class="relative">
            <flux:input
                wire:model="password"
                label="{{ __('Password') }}"
                type="password"
                name="password"
                required
                autocomplete="current-password"
                placeholder="Password"
            />

            @if (Route::has('password.request'))
                <x-text-link class="absolute right-0 top-0" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </x-text-link>
            @endif
        </div>

        <!-- Remember Me -->
        <flux:checkbox wire:model="remember" label="{{ __('Remember me') }}" />

        <div class="flex items-center justify-end">
            <flux:button variant="primary" type="submit" class="w-full">
                Masuk ke {{ $portalBadge }}
            </flux:button>
        </div>
    </form>

    <div class="text-center text-sm text-zinc-600 dark:text-zinc-400">
        <x-text-link href="{{ route('login') }}" wire:navigate>
            Pilih portal login lain
        </x-text-link>
    </div>
</div>
