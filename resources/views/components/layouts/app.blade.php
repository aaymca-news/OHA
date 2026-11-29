@props(['title', 'subtitle' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Only the public front page is for search engines. --}}
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/aaymca-icon.png') }}">
    @include('partials.display-preferences')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen" x-data="layout">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:m-sm focus:p-sm focus:bg-surface-container-lowest focus:z-50">Skip to content</a>
    @include('partials.demo-banner')

    <div class="flex min-h-screen">
        {{--
            Sidebar. On wide screens it can be dragged wider (up to a quarter of the window)
            and hidden altogether; on small screens it opens over the page from the menu button.
        --}}
        {{-- On small screens the open menu floats over the page; tapping outside or Escape closes it. --}}
        <div x-show="menu" x-cloak x-on:click="menu = false" class="lg:hidden fixed inset-0 z-30 bg-primary/40" aria-hidden="true"></div>
        <div id="sidebar" class="sidebar-shell w-[16.5rem] max-w-[85vw] shrink-0 lg:relative bg-[#faf9f7] border-r border-[#eceae5] hidden lg:block"
             :class="menu ? '!block fixed inset-y-0 left-0 z-40 shadow-lg' : ''" x-on:keydown.escape.window="menu = false">
            <aside class="bg-[#faf9f7] text-on-surface flex flex-col sticky top-0 h-visible-screen" aria-label="Main menu">
                {{-- The menu's own header: the logo, and the button that hides the menu (closes it on phones). --}}
                <div class="flex items-start gap-xs pl-[18px] pr-md pt-[20px] pb-[14px]">
                    <a href="{{ route('dashboard') }}" class="block flex-1 min-w-0">
                        <img src="{{ asset('images/aaymca-logo.png') }}" alt="{{ __('oha.app.org') }}" width="1200" height="452" class="w-[150px] max-w-full h-auto">
                    </a>
                    <button type="button" x-on:click="toggleSidebar()" aria-controls="sidebar"
                            aria-label="Hide the menu" title="Hide the menu"
                            class="-mt-0.5 -mr-1 shrink-0 w-8 h-8 grid place-items-center rounded-full bg-surface-container-lowest border border-[#e4e1db] shadow-[0_1px_2px_rgba(20,20,20,0.05)] text-[#6b6a70] transition-colors hover:text-on-surface hover:border-[#cfcbc3] hover:shadow-[0_1px_3px_rgba(20,20,20,0.10)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        {{-- The icon font sets its own display, so showing or hiding goes on a wrapper. --}}
                        <span class="lg:hidden"><span class="material-symbols-outlined text-[1.25rem] align-middle" aria-hidden="true">close</span></span>
                        <span class="hidden lg:inline-grid place-items-center"><x-panel-icon /></span>
                    </button>
                </div>
                <nav class="px-[12px] pt-1 pb-[12px] flex flex-col gap-0.5 flex-1 overflow-y-auto" aria-label="Main">
                    @php($group = null)
                    @foreach ($navigation as $item)
                        {{-- The menu in groups, each under a small caption (a movement’s own users: Library only). --}}
                        @if (($item['group'] ?? null) !== $group)
                            @php($group = $item['group'] ?? null)
                            @if ($group)
                                <p class="mt-[18px] mb-1.5 mx-[12px] text-[0.6875rem] font-semibold uppercase tracking-[0.08em] text-[#8a8880]">{{ __('oha.nav.group.'.$group) }}</p>
                            @endif
                        @endif
                        @php($isActive = request()->routeIs($item['active']))
                        <a href="{{ route($item['route'], $item['params']) }}" @if ($isActive) aria-current="page" @endif
                           @class([
                               'flex items-center gap-[12px] min-h-10 px-[12px] py-1.5 rounded-[10px] text-[0.90625rem]',
                               'bg-surface-container-lowest text-on-surface font-semibold shadow-[0_1px_2px_rgba(20,20,20,0.06),0_0_0_1px_#eceae5]' => $isActive,
                               'text-[#2b2a2e] font-medium hover:bg-[#f0eeea]' => ! $isActive,
                           ])>
                            <span @class(['material-symbols-outlined text-[1.25rem]', 'text-brand-red-ink' => $isActive, 'text-[#6b6a70]' => ! $isActive]) aria-hidden="true">{{ $item['icon'] }}</span>
                            {{-- Long names wrap ("Zambia YMCA Health Assessment Evidence Library"), never cut off. --}}
                            <span class="flex-1 min-w-0 break-words leading-snug">{{ $item['label'] }}</span>
                            @if ($item['badge'] > 0)
                                <span @class([
                                    'inline-flex items-center justify-center h-[22px] min-w-[22px] px-2 rounded-full text-[0.75rem] font-bold',
                                    'bg-critical-wash text-critical-ink' => $item['tone'] === 'critical',
                                    'bg-warning-wash text-warning-ink' => $item['tone'] !== 'critical',
                                ])>{{ $item['badge'] }}<span class="sr-only"> waiting</span></span>
                            @endif
                        </a>
                    @endforeach
                </nav>
            </aside>

            {{-- Drag (or use the arrow keys on) the edge to resize. Double-click to reset. --}}
            <div role="separator" tabindex="0" aria-orientation="vertical" aria-controls="sidebar" aria-label="Resize the menu"
                 :aria-valuenow="width" aria-valuemin="208" :aria-valuemax="maxWidth()"
                 class="hidden lg:block absolute inset-y-0 -right-1.5 w-3 cursor-col-resize group z-10 touch-none"
                 x-on:pointerdown="startResize($event)" x-on:dblclick="resetWidth()" x-on:keydown="keyResize($event)">
                <span class="absolute inset-y-0 left-1/2 -translate-x-1/2 w-1 rounded bg-transparent group-hover:bg-brand-red group-focus-visible:bg-brand-red" aria-hidden="true"></span>
            </div>
        </div>

        <div class="flex-1 min-w-0 flex flex-col">
            {{-- Top bar --}}
            <header class="sticky top-0 z-30 bg-surface-container-lowest/95 backdrop-blur border-b-[1.5px] border-outline-variant">
                {{--
                    On phones the search box is a button: it opens a full-width search row beneath,
                    so the menu, logo, notifications and account stay clear of each other.
                --}}
                <div class="flex flex-wrap items-center gap-x-sm gap-y-2 sm:gap-md px-md sm:px-lg py-2" x-data="{ find: false }">
                    {{--
                        Opening the menu: on phones and tablets a menu button; on wide screens only
                        once the menu has been hidden (the button to hide it is in the menu itself).
                    --}}
                    <button type="button" x-on:click="toggleSidebar()" aria-controls="sidebar" :aria-expanded="sidebarOpen()"
                            aria-label="Show the menu" title="Show the menu"
                            class="topbar-expand shrink-0 w-9 h-9 lg:w-8 lg:h-8 grid place-items-center rounded-full text-[#6b6a70] transition-colors hover:text-on-surface hover:bg-[#f0eeea] lg:bg-surface-container-lowest lg:border lg:border-[#e4e1db] lg:shadow-[0_1px_2px_rgba(20,20,20,0.05)] lg:hover:bg-surface-container-lowest lg:hover:border-[#cfcbc3]">
                        <span class="lg:hidden"><span class="material-symbols-outlined text-[1.5rem] align-middle" aria-hidden="true">menu</span></span>
                        <span class="hidden lg:inline-grid place-items-center"><x-panel-icon open /></span>
                    </button>
                    <a href="{{ route('dashboard') }}" class="topbar-logo shrink min-w-0">
                        <img src="{{ asset('images/aaymca-logo.png') }}" alt="{{ __('oha.app.org') }}" width="1200" height="452" class="h-8 w-auto max-w-full">
                    </a>

                    <form method="GET" action="{{ route('search') }}" role="search" id="top-search"
                          :class="find ? 'flex order-last basis-full' : 'hidden sm:flex'"
                          class="hidden sm:flex relative flex-1 min-w-0 sm:max-w-[28rem]">
                        <label for="q" class="sr-only">Search movements and assessments</label>
                        <span class="material-symbols-outlined absolute left-2 top-1/2 -translate-y-1/2 text-[1.125rem] text-on-surface-variant" aria-hidden="true">search</span>
                        <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Search movements, assessments…" x-ref="q"
                               class="w-full pl-8 pr-3 py-1.5 text-[0.9375rem] rounded border-[1.5px] border-outline bg-surface-container-lowest focus:border-primary">
                    </form>

                    <div class="ml-auto flex items-center gap-sm sm:gap-md shrink-0">
                    <button type="button" class="sm:hidden p-1.5 rounded-full hover:bg-surface-container flex items-center" aria-controls="top-search"
                            :aria-expanded="find" :aria-label="find ? 'Close search' : 'Search'" aria-label="Search"
                            x-on:click="find = ! find; if (find) $nextTick(() => $refs.q.focus())">
                        <span class="material-symbols-outlined" aria-hidden="true" x-text="find ? 'close' : 'search'">search</span>
                    </button>
                    <a href="{{ route('notifications.index') }}" class="relative p-1.5 rounded-full hover:bg-surface-container" aria-label="Notifications{{ $unread ? ', '.$unread.' unread' : '' }}">
                        <span class="material-symbols-outlined" aria-hidden="true">notifications</span>
                        @if ($unread)
                            <span class="absolute -top-1.5 -right-1.5 min-w-[1.375rem] h-[1.375rem] px-1 rounded-full bg-brand-red-ink text-white text-[0.8125rem] font-bold flex items-center justify-center" aria-hidden="true">{{ $unread > 9 ? '9+' : $unread }}</span>
                        @endif
                    </a>

                    <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                        <button type="button" x-on:click="open = ! open" :aria-expanded="open" aria-haspopup="true"
                                aria-label="Your account: {{ auth()->user()->name }}"
                                class="flex items-center gap-sm p-1 sm:pr-2 rounded-full border-[1.5px] border-outline-variant hover:border-primary">
                            <x-avatar :user="auth()->user()" />
                            <span class="text-left leading-tight hidden md:block">
                                <span class="block text-[0.875rem] font-semibold text-primary">{{ auth()->user()->name }}</span>
                                <span class="block text-[0.8125rem] text-on-surface-variant">{{ auth()->user()->role->label() }}{{ auth()->user()->movement ? ' · '.auth()->user()->movement->name : '' }}</span>
                            </span>
                            <span class="hidden sm:inline"><span class="material-symbols-outlined text-[1.125rem] text-on-surface-variant align-middle" aria-hidden="true">expand_more</span></span>
                        </button>
                        <div x-show="open" x-cloak class="absolute right-0 mt-1 w-64 max-w-[calc(100vw-2rem)] bg-surface-container-lowest border-[1.5px] border-outline-variant rounded-lg py-xs text-[0.9375rem] shadow-md">
                            {{-- Text size: remembered on this device. Everything is sized in rem, so it all scales. --}}
                            <div class="px-md py-2 border-b border-surface-container">
                                @include('partials.text-size', ['id' => 'text-scale-menu'])
                            </div>
                            <a href="{{ route('profile.show') }}" class="flex items-center gap-sm px-md py-2 hover:bg-surface-container">
                                <span class="material-symbols-outlined text-[1.125rem]" aria-hidden="true">account_circle</span>{{ __('oha.nav.profile') }}
                            </a>
                            <a href="{{ route('security.show') }}" class="flex items-center gap-sm px-md py-2 hover:bg-surface-container">
                                <span class="material-symbols-outlined text-[1.125rem]" aria-hidden="true">lock</span>{{ __('oha.nav.security') }}
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button class="w-full text-left px-md py-2 hover:bg-surface-container">Sign out</button>
                            </form>
                        </div>
                    </div>
                    </div>
                </div>
            </header>

            <main id="main" class="flex-1 px-md py-md sm:px-lg sm:py-lg w-full max-w-[1280px] flex flex-col gap-md">
                @if (! $health['ok'] && \App\Support\SystemHealth::shouldWarn(auth()->user()))
                    <x-callout :tone="$health['severity'] === 'critical' ? 'critical' : 'serious'" icon="warning" title="Roles still to be appointed" alert>
                        <p>{{ implode(' ', $health['problems']) }}</p>
                        @if ($health['movements_without_gs'] !== [])
                            <details>
                                <summary class="cursor-pointer underline">Movements without a National General Secretary ({{ count($health['movements_without_gs']) }})</summary>
                                <p class="mt-xs">{{ implode(', ', $health['movements_without_gs']) }}</p>
                            </details>
                        @endif
                        @can('manage', \App\Models\User::class)
                            <x-button :href="route('admin.users.index')" size="sm" class="self-start">Appoint in Users &amp; Roles</x-button>
                        @endcan
                    </x-callout>
                @endif

                <div class="flex flex-wrap items-start gap-md">
                    <div class="flex-1 min-w-[min(15rem,100%)]">
                        <h1 class="text-[1.5rem] font-bold text-primary leading-tight">{{ $title }}</h1>
                        @if ($subtitle)
                            <p class="text-[0.9375rem] text-on-surface-variant mt-1">{{ $subtitle }}</p>
                        @endif
                        {{-- Optional details beneath the title (a movement's head office, zone and membership). --}}
                        @isset($meta)
                            <div class="mt-sm">{{ $meta }}</div>
                        @endisset
                    </div>
                    {{ $actions ?? '' }}
                </div>

                <x-flash />
                {{ $slot }}

                {{-- The foot of every page: privacy and data protection, open to everyone (29 Nov 2026). --}}
                <footer class="mt-auto pt-md border-t border-[#ebe9e4] flex flex-wrap gap-x-md gap-y-xs text-[0.8125rem] text-on-surface-variant">
                    <span>&copy; {{ now()->year }} {{ __('oha.app.org') }}</span>
                    <a href="{{ route('privacy') }}" class="font-semibold text-on-surface underline decoration-[#d3d0c9] underline-offset-2 hover:decoration-on-surface">Privacy and data protection</a>
                </footer>
            </main>
        </div>
    </div>
    {{-- Signed out after 30 minutes without activity, unless "Keep me signed in" was ticked. --}}
    @if (auth()->check() && ! session('oha.kept_signed_in'))
        @include('partials.idle-sign-out')
    @endif
    {{-- Just after a password change: "Sign out your other devices?" --}}
    @if (auth()->check() && session('oha.offer_sign_out_others'))
        @include('partials.sign-out-others-offer')
    @endif
    @include('partials.cookie-notice')
</body>
</html>
