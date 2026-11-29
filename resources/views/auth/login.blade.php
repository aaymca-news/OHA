@php
    // The demo site: in a visitor's own demo, "Choose who to be" (one click each); in the
    // showcase, the Super Administrator's own sign-in. Anywhere else, the usual sign-in.
    $demo = (bool) config('oha.demo');
    $showcase = $demo && \App\Demo\Sandboxes::showcase();
@endphp
<x-layouts.guest :title="$showcase ? 'Showcase sign-in' : ($demo ? 'Choose who to be' : 'Sign in')">
    @if ($demo && ! $showcase)
        {{-- The demo site only: one click per person, no password (no email sign-in here). --}}
        @include('demo.choose')
    @else
        @if ($showcase)
            <p class="text-[0.875rem] text-on-surface-variant mb-md">
                For the demo’s Super Administrator only. What you prepare here, every visitor gets a copy of when they register or start over.
            </p>
        @endif
        <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-md">
            @csrf
            <x-input name="email" label="Email" type="email" autocomplete="username" required autofocus />
            <x-input name="password" label="Password" type="password" autocomplete="current-password" required />

            {{-- Never ticked for them (decided 29 Nov 2026): only the person ticks it, on their own computer. --}}
            <label class="flex items-start gap-sm text-[0.875rem]">
                <input type="checkbox" name="remember" value="1" class="mt-[3px] size-4 flex-none accent-[#1c1b1f]">
                <span class="flex flex-col gap-[2px]">
                    <span>Keep me signed in on this device for 14 days</span>
                    <span class="text-[0.8125rem] text-on-surface-variant">Only on your own device. Without it, you are signed out after {{ config('oha.sign_in.idle_minutes') }} minutes without activity.</span>
                </span>
            </label>

            <x-button>Sign in</x-button>

            @unless ($showcase)
                <a href="{{ route('password.request') }}" class="text-[0.875rem] font-semibold text-on-surface underline decoration-[#d3d0c9] underline-offset-2 hover:decoration-on-surface self-start">Forgotten your password?</a>
            @endunless
        </form>

        @unless ($showcase)
            <p class="text-[0.8125rem] text-on-surface-variant mt-md">
                Accounts are created by the AAYMCA Administrators. If you need access, ask one of them for an invitation.
            </p>
        @endunless
    @endif
</x-layouts.guest>
