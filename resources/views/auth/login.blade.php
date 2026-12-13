<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign In — AeroMonitor</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-bg p-4 text-text-primary antialiased">
    <main class="w-full max-w-md">
        <x-ui.card padding="p-6">
            <div class="flex items-center gap-2.5">
                <x-ui.logo class="h-8 w-8" />
                <div>
                    <span class="block text-xs font-medium text-text-muted">AeroMonitor</span>
                    <h1 class="text-xl font-semibold text-text-primary">Sign in to your account</h1>
                </div>
            </div>

            @if (session('status'))
                <div class="mt-4">
                    <x-ui.alert-banner tone="ok" :message="session('status')" />
                </div>
            @endif

            <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
                @csrf
                @if (! empty($redirectTo))
                    <input type="hidden" name="redirect_to" value="{{ $redirectTo }}">
                @endif

                <x-ui.input
                    id="email"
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
                        <label for="password" class="text-sm font-medium text-text-secondary">Password</label>
                        <a href="{{ route('password.request') }}" class="text-xs font-medium text-accent hover:underline">Forgot password?</a>
                    </div>
                    <x-ui.input
                        id="password"
                        name="password"
                        type="password"
                        icon="lock"
                        autocomplete="current-password"
                        :passwordToggle="true"
                        :error="$errors->first('password')"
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

            @if (config('aeromonitor.registration_enabled'))
                <p class="mt-4 text-center text-xs text-text-muted">
                    Don't have an account?
                    <a href="{{ route('register') }}" class="font-medium text-accent hover:underline">Register here</a>.
                </p>
            @endif
        </x-ui.card>
    </main>
</body>
</html>
