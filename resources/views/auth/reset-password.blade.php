<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Set New Password — AeroMonitor</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-bg p-4 text-text-primary antialiased">
    <main class="w-full max-w-md">
        <x-ui.card padding="p-6">
            <h1 class="text-xl font-semibold text-text-primary">Set a new password</h1>

            <form method="POST" action="{{ route('password.update') }}" class="mt-5 space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <x-ui.input id="email" name="email" type="email" label="Email" autocomplete="email" :value="old('email', $email)" :error="$errors->first('email')" required />
                <x-ui.input id="password" name="password" type="password" label="New Password" autocomplete="new-password" :passwordToggle="true" :error="$errors->first('password')" required />
                <x-ui.input id="password_confirmation" name="password_confirmation" type="password" label="Confirm Password" autocomplete="new-password" :passwordToggle="true" required />

                <x-ui.button type="submit" variant="primary" class="w-full">Reset Password</x-ui.button>
            </form>
        </x-ui.card>
    </main>
</body>
</html>
