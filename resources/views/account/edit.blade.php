<x-layouts.app title="Account">
    <div class="mx-auto max-w-xl space-y-6">
        <div class="flex items-center justify-between gap-4">
            <h1 class="text-[1.75rem] leading-9 font-semibold tracking-[-0.02em] text-text-primary">Account</h1>
            <x-ui.button href="{{ route('account.password') }}" variant="secondary" size="sm">
                Change Password
            </x-ui.button>
        </div>

        <x-ui.card padding="p-6">
            <form method="POST" action="{{ route('account.update') }}" class="space-y-4">
                @csrf
                @method('PUT')

                <x-ui.input
                    id="account-name"
                    name="name"
                    label="Full Name"
                    autocomplete="name"
                    :value="old('name', $user->name)"
                    :error="$errors->first('name')"
                    required
                />

                <x-ui.input
                    id="account-email"
                    name="email"
                    type="email"
                    label="Email Address"
                    autocomplete="email"
                    :value="old('email', $user->email)"
                    :error="$errors->first('email')"
                    required
                />

                <div class="flex items-center gap-3 pt-2">
                    <x-ui.button type="submit" variant="primary">Save Account</x-ui.button>
                    <x-ui.button href="{{ route('settings.edit') }}" variant="secondary">Back to Settings</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
