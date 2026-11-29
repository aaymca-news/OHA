{{--
    The second step of signing in on a device not used before (decided 29 Nov 2026):
    the 6-digit code emailed to the person. Expects $email (masked), $failed (the email could
    not be sent) and $minutes. The demo site's visitors use it too, with their own $routes
    (verify, resend, cancel) and $helper (who to ask).
--}}
@php
    $routes = ($routes ?? []) + ['verify' => 'sign-in.code.verify', 'resend' => 'sign-in.code.resend', 'cancel' => 'sign-in.code.cancel'];
    $helper ??= 'a Technical Administrator at AAYMCA';
@endphp
<x-layouts.guest title="Check your email">
    <div class="flex flex-col gap-md">
        <p class="text-[0.9375rem] text-on-surface-variant">
            This is the first time you are signing in on this device. To make sure it is you,
            we have emailed a 6-digit code to <strong class="text-on-surface">{{ $email }}</strong>. It works for {{ $minutes }} minutes.
        </p>

        @if ($failed)
            <x-callout tone="warning">
                We could not send the email just now. Try “Send a new code” in a minute. If it still does not come, ask {{ $helper }} to help you.
            </x-callout>
        @endif

        <form method="POST" action="{{ route($routes['verify']) }}" class="flex flex-col gap-md">
            @csrf
            <x-input name="code" label="Code from the email" inputmode="numeric" autocomplete="one-time-code" maxlength="7"
                     placeholder="123456" required autofocus class="tracking-[0.3em] text-[1.25rem] font-semibold" />
            <x-button>Sign in</x-button>
        </form>

        <div class="flex flex-wrap items-center gap-x-md gap-y-sm text-[0.875rem]">
            <form method="POST" action="{{ route($routes['resend']) }}" class="flex">
                @csrf
                <x-button variant="link" icon="refresh">Send a new code</x-button>
            </form>
            <form method="POST" action="{{ route($routes['cancel']) }}" class="flex">
                @csrf
                <x-button variant="link" icon="arrow_back">Back to sign in</x-button>
            </form>
        </div>

        <p class="text-[0.8125rem] text-on-surface-variant">
            Not in your inbox? Look in the spam or junk folder. After this, you will not be asked for a code on this device again.
        </p>
    </div>
</x-layouts.guest>
