@props([
    'title' => 'AeroMonitor',
])

@php
    $navDevices = \App\Models\Device::query()->orderBy('name')->get();
    $selectedId = session('selected_device_id');
    $activeNavDevice = $navDevices->firstWhere('id', $selectedId) ?? $navDevices->first();
    $isAuthenticated = auth()->check();
    $navItems = [
        ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'layout-dashboard', 'authOnly' => false],
        ['label' => 'Historical Data', 'route' => 'history.index', 'icon' => 'chart-line', 'authOnly' => false],
        ['label' => 'Alerts', 'route' => 'alerts.index', 'icon' => 'triangle-alert', 'authOnly' => false],
        ['label' => 'Devices', 'route' => 'devices.index', 'icon' => 'laptop', 'authOnly' => true],
        ['label' => 'Settings', 'route' => 'settings.edit', 'icon' => 'settings', 'authOnly' => true],
    ];
@endphp

<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — AeroMonitor</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-bg text-text-primary antialiased" x-data="appShell()">
    <a href="#main-content" class="skip-link">Skip to main content</a>

    <div class="flex min-h-screen">
        <!-- Desktop Sidebar -->
        <aside class="sticky top-0 hidden h-dvh w-60 shrink-0 self-start border-r border-border bg-surface lg:flex lg:flex-col">
            <div class="flex h-14 shrink-0 items-center gap-2.5 border-b border-border px-5">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 text-text-primary">
                    <x-ui.logo class="h-7 w-7" />
                    <span class="text-base font-semibold tracking-tight">AeroMonitor</span>
                </a>
            </div>

            <nav aria-label="Primary" class="flex-1 space-y-1 overflow-y-auto p-3">
                @foreach ($navItems as $item)
                    @if (! $item['authOnly'] || $isAuthenticated)
                        @php $active = request()->routeIs($item['route']); @endphp
                        <a
                            href="{{ route($item['route']) }}"
                            class="relative flex min-h-11 items-center gap-3 rounded-[var(--radius-md)] px-3 text-sm font-medium transition-colors duration-150 {{ $active ? 'bg-accent-fill text-on-accent-fill' : 'text-text-secondary hover:bg-surface-elevated hover:text-text-primary' }}"
                            @if($active) aria-current="page" @endif
                        >
                            @if ($active)
                                <span class="absolute inset-y-2 left-0 w-0.5 rounded-r bg-accent" aria-hidden="true"></span>
                            @endif
                            <x-ui.icon :name="$item['icon']" class="h-4 w-4 shrink-0" />
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endif
                @endforeach
            </nav>
        </aside>

        <!-- Mobile Slide-Over Drawer -->
        <div
            x-show="mobileNavOpen"
            x-cloak
            class="fixed inset-0 z-50 lg:hidden"
            @keydown.escape.window="mobileNavOpen = false"
        >
            <div class="drawer-backdrop fixed inset-0" @click="mobileNavOpen = false" aria-hidden="true"></div>
            <aside class="relative flex h-full w-60 flex-col border-r border-border bg-surface">
                <div class="flex h-14 items-center justify-between border-b border-border px-4">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 text-text-primary">
                        <x-ui.logo class="h-7 w-7" />
                        <span class="text-base font-semibold tracking-tight">AeroMonitor</span>
                    </a>
                    <button
                        type="button"
                        @click="mobileNavOpen = false"
                        aria-label="Close menu"
                        class="flex h-10 w-10 items-center justify-center rounded-[var(--radius-md)] text-text-muted hover:bg-surface-muted hover:text-text-primary"
                    >
                        <x-ui.icon name="x" class="h-5 w-5" />
                    </button>
                </div>

                <nav aria-label="Mobile" class="flex-1 space-y-1 p-3">
                    @foreach ($navItems as $item)
                        @if (! $item['authOnly'] || $isAuthenticated)
                            @php $active = request()->routeIs($item['route']); @endphp
                            <a
                                href="{{ route($item['route']) }}"
                                class="relative flex min-h-11 items-center gap-3 rounded-[var(--radius-md)] px-3 text-sm font-medium transition-colors duration-150 {{ $active ? 'bg-accent-fill text-on-accent-fill' : 'text-text-secondary hover:bg-surface-elevated hover:text-text-primary' }}"
                                @if($active) aria-current="page" @endif
                            >
                                <x-ui.icon :name="$item['icon']" class="h-4 w-4 shrink-0" />
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endif
                    @endforeach
                </nav>
            </aside>
        </div>

        <!-- Main Column -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="relative sticky top-0 z-20 flex h-14 items-center justify-between gap-3 border-b border-border bg-surface px-4 md:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <button
                        type="button"
                        @click="mobileNavOpen = true"
                        aria-label="Open menu"
                        class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-md)] text-text-secondary hover:bg-surface-elevated hover:text-text-primary lg:hidden"
                    >
                        <x-ui.icon name="menu" class="h-5 w-5" />
                    </button>

                    <x-ui.device-switcher :devices="$navDevices" :activeDevice="$activeNavDevice" />
                </div>

                <div class="flex items-center gap-2">
                    @if ($isAuthenticated)
                        <x-ui.notification-panel />

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-ui.button type="submit" variant="secondary" size="sm" aria-label="Sign out">
                                <x-ui.icon name="log-out" class="h-4 w-4" />
                                <span class="hidden sm:inline">Sign out</span>
                            </x-ui.button>
                        </form>
                    @else
                        <x-ui.button
                            type="button"
                            variant="secondary"
                            size="sm"
                            @click="$dispatch('open-auth-modal')"
                        >
                            <x-ui.icon name="log-in" class="h-4 w-4" />
                            <span>Sign in</span>
                        </x-ui.button>
                    @endif
                </div>

                <div
                    x-show="loading"
                    x-cloak
                    class="fixed inset-x-0 top-0 z-[100] h-1 overflow-hidden bg-blue-500/20"
                    role="status"
                    aria-label="Loading"
                >
                    <span class="footer-loading-bar block h-full w-1/3 rounded-full bg-blue-500"></span>
                </div>
            </header>

            <main id="main-content" tabindex="-1" class="mx-auto w-full max-w-screen-2xl flex-1 p-4 md:p-6 xl:p-8">
                @if (session('status'))
                    <x-ui.alert-banner tone="ok" :message="session('status')" :auto-dismiss="4000" class="mb-6" />
                @endif

                @if (session('error'))
                    <div class="mb-6">
                        <x-ui.alert-banner tone="danger" :message="session('error')" />
                    </div>
                @endif

                {{ $slot }}
            </main>
        </div>
    </div>

    @guest
        <x-ui.auth-modal />
    @endguest

    <x-ui.toast />

</body>
</html>
