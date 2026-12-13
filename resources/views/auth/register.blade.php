<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register — AeroMonitor</title>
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
                    <h1 class="text-xl font-semibold text-text-primary">Create an account</h1>
                </div>
            </div>

            <form method="POST" action="{{ route('register.store') }}" class="mt-6 space-y-4">
                @csrf

                <x-ui.input id="name" name="name" label="Name" autocomplete="name" :value="old('name')" :error="$errors->first('name')" required autofocus />
                <x-ui.input id="email" name="email" type="email" label="Email" autocomplete="email" :value="old('email')" :error="$errors->first('email')" required />
                <x-ui.input id="password" name="password" type="password" label="Password" autocomplete="new-password" :passwordToggle="true" :error="$errors->first('password')" required />
                <x-ui.input id="password_confirmation" name="password_confirmation" type="password" label="Confirm Password" autocomplete="new-password" :passwordToggle="true" required />

                <x-ui.button type="submit" variant="primary" class="w-full">Register</x-ui.button>
            </form>

            <p class="mt-4 text-center text-xs text-text-muted">
                Already have an account?
                <a href="{{ route('login') }}" class="font-medium text-accent hover:underline">Sign in</a>.
            </p>
        </x-ui.card>
    </main>
</body>
</html>
