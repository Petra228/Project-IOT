<x-layouts.app title="Change Password">
    <div class="mx-auto max-w-xl space-y-6">
        <div class="flex items-center justify-between gap-4">
            <h1 class="text-[1.75rem] leading-9 font-semibold tracking-[-0.02em] text-text-primary">Change Password</h1>
            <x-ui.button href="{{ route('account.edit') }}" variant="secondary" size="sm">
                Account Profile
            </x-ui.button>
        </div>

        <x-ui.card padding="p-6">
            <form method="POST" action="{{ route('account.password.update') }}" class="space-y-4">
                @csrf
                @method('PUT')

                <x-ui.input
                    id="current_password"
                    name="current_password"
                    type="password"
                    label="Current Password"
                    autocomplete="current-password"
                    :passwordToggle="true"
                    :error="$errors->first('current_password')"
                    required
                />

                <x-ui.input
                    id="password"
                    name="password"
                    type="password"
                    label="New Password"
                    autocomplete="new-password"
                    :passwordToggle="true"
                    hint="Minimum 8 characters."
                    :error="$errors->first('password')"
                    required
                />

                <x-ui.input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    label="Confirm New Password"
                    autocomplete="new-password"
                    :passwordToggle="true"
                    required
                />

                <div class="flex items-center gap-3 pt-2">
                    <x-ui.button type="submit" variant="primary">Update Password</x-ui.button>
                    <x-ui.button href="{{ route('settings.edit') }}" variant="secondary">Cancel</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
