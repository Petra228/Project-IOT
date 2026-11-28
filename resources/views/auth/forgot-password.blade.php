<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot Password — AeroMonitor</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-bg p-4 text-text-primary antialiased">
    <main class="w-full max-w-md">
        <x-ui.card padding="p-6">
            <h1 class="text-xl font-semibold text-text-primary">Reset your password</h1>
            <p class="mt-1 text-sm text-text-secondary">Enter your email address to receive a password reset link.</p>

            @if (session('status'))
                <div class="mt-4">
                    <x-ui.alert-banner tone="ok" :message="session('status')" />
                </div>
            @endif

            <form method="POST" action="{{ route('password.email') }}" class="mt-5 space-y-4">
                @csrf
                <x-ui.input id="email" name="email" type="email" label="Email" autocomplete="email" :value="old('email')" :error="$errors->first('email')" required autofocus />
                <x-ui.button type="submit" variant="primary" class="w-full">Send Reset Link</x-ui.button>
            </form>

            <p class="mt-4 text-center text-xs text-text-muted">
                <a href="{{ route('login') }}" class="font-medium text-accent hover:underline">Back to Sign In</a>
            </p>
        </x-ui.card>
    </main>
</body>
</html>
