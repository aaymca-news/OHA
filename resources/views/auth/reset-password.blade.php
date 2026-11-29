{{--
    A forgotten password, second step (decided 29 Nov 2026): the 6-digit code emailed to the
    address typed, and the new password. Expects $email.
--}}
<x-layouts.guest title="Choose a new password">
    <div class="flex flex-col gap-md">
        <p class="text-[0.875rem] text-on-surface-variant">
            Type the code sent to <strong class="text-on-surface">{{ $email }}</strong> and choose your new password. The code works for {{ config('oha.sign_in.code_minutes') }} minutes.
        </p>

        <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-md">
            @csrf
            <x-input name="code" label="Code from the email" inputmode="numeric" autocomplete="one-time-code" maxlength="7"
                     placeholder="123456" required autofocus class="tracking-[0.3em] text-[1.25rem] font-semibold" />
            <x-input name="password" label="New password" type="password" autocomplete="new-password" required
                     hint="At least 12 characters, with upper- and lower-case letters and a number." />
            <x-input name="password_confirmation" label="Repeat the new password" type="password" autocomplete="new-password" required />
            <x-button>Save the new password</x-button>
        </form>

        <div class="flex flex-wrap items-center gap-x-md gap-y-sm text-[0.875rem]">
            <form method="POST" action="{{ route('password.email') }}" class="flex">
                @csrf
                <input type="hidden" name="email" value="{{ $email }}">
                <x-button variant="link" icon="refresh">Send a new code</x-button>
            </form>
            <x-button variant="link" icon="arrow_back" :href="route('login')">Back to sign in</x-button>
        </div>

        <p class="text-[0.8125rem] text-on-surface-variant">
            Not in your inbox? Look in the spam or junk folder. If it does not come, a Technical Administrator at AAYMCA can help.
        </p>
    </div>
</x-layouts.guest>
