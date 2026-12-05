@props([
    'redirectTo' => null,
])

<dialog
    id="auth-login-dialog"
    aria-labelledby="auth-login-dialog-title"
    closedby="any"
    class="w-[calc(100%-2rem)] max-w-md"
    x-data="authModal({{ Js::from(session('open_login', false)) }})"
>
    <div class="p-6">
        <div class="flex items-start justify-between gap-4">
            <div class="flex items-center gap-2.5">
                <x-ui.logo class="h-7 w-7" />
                <div>
                    <span class="block text-sm font-semibold text-text-primary">AeroMonitor</span>
                    <h1 id="auth-login-dialog-title" class="text-lg font-semibold text-text-primary">Sign in to your account</h1>
                </div>
            </div>
            <button
                type="button"
                @click="close()"
                aria-label="Close sign in dialog"
                class="flex h-9 w-9 items-center justify-center rounded-[var(--radius-md)] text-text-muted hover:bg-surface-muted hover:text-text-primary"
            >
                <x-ui.icon name="x" class="h-4 w-4" />
            </button>
        </div>

        <form method="POST" action="{{ route('login.store') }}" class="mt-5 space-y-4">
            @csrf
            <input type="hidden" name="from_modal" value="1">
            <input type="hidden" name="redirect_to" x-model="redirectTo">

            <x-ui.input
                id="modal-login-email"
                name="email"
                type="email"
                label="Email"
                icon="mail"
                autocomplete="email"
                :value="old('email')"
                :error="$errors->first('email')"
                required
                autofocus
            />

            <div>
                <div class="mb-1.5 flex items-center justify-between">
                    <label for="modal-login-password" class="text-sm font-medium text-text-secondary">Password</label>
                    <a href="{{ route('password.request') }}" class="text-xs font-medium text-accent hover:underline">Forgot password?</a>
                </div>
                <x-ui.input
                    id="modal-login-password"
                    name="password"
                    type="password"
                    icon="lock"
                    autocomplete="current-password"
                    :passwordToggle="true"
                    required
                />
            </div>

            <label class="flex items-center gap-2 text-sm text-text-secondary">
                <input
                    type="checkbox"
                    name="remember"
                    value="1"
                    class="h-4 w-4 rounded border-border-strong bg-surface-muted accent-accent"
                    @checked(old('remember'))
                >
                <span>Remember this device</span>
            </label>

            <x-ui.button type="submit" variant="primary" class="w-full">
                Sign In
            </x-ui.button>
        </form>

        <p class="mt-4 text-center text-xs text-text-muted">
            @if (config('aeromonitor.registration_enabled'))
                Don't have an account?
                <a href="{{ route('register') }}" class="font-medium text-accent hover:underline">Register here</a>.
            @else
                Need an account? Ask a household member to create one via the CLI.
            @endif
        </p>
    </div>
</dialog>
