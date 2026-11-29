<x-layouts.guest title="Reset your password">
    {{-- A code by email, not a link (decided 29 Nov 2026): PasswordCodeController. --}}
    <p class="text-[0.875rem] text-on-surface-variant mb-md">
        Enter the email address on your account. We will send a 6-digit code to it, and on the next page you type the code and choose your new password.
    </p>

    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-md">
        @csrf
        <x-input name="email" label="Email" type="email" autocomplete="username" required autofocus />
        <x-button>Email me a code</x-button>
        <a href="{{ route('login') }}" class="text-[0.875rem] text-primary underline self-start">Back to sign in</a>
    </form>
</x-layouts.guest>
