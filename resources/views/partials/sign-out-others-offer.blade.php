{{--
    Just after a password change (from Security, or a forgotten password): "Sign out your other
    devices?" (decided 29 Nov 2026). Yes signs out and forgets every other browser and phone;
    No closes the box. App\Support\SignOutOthersOffer.
--}}
<div x-data="{ open: true }" x-on:keydown.escape.window="open = false">
    <div x-show="open" x-transition.opacity class="fixed inset-0 z-50 grid place-items-center bg-primary/40 p-md">
        <div role="dialog" aria-modal="true" aria-labelledby="others-title" aria-describedby="others-text"
             class="w-full max-w-[28rem] rounded-2xl border border-[#e7e5e0] bg-surface-container-lowest p-lg shadow-[0_12px_40px_rgba(20,20,20,0.18)] flex flex-col gap-md">
            <div class="flex items-start gap-sm">
                <span class="grid size-10 flex-none place-items-center rounded-xl bg-[#f2f1ee] text-on-surface" aria-hidden="true">
                    <span class="material-symbols-outlined text-[1.375rem]">devices</span>
                </span>
                <div class="flex flex-col gap-xs min-w-0">
                    <h2 id="others-title" class="text-[1.125rem] font-bold text-on-surface">Sign out your other devices?</h2>
                    <p id="others-text" class="text-[0.9375rem] text-on-surface-variant">
                        Your password has changed. You may still be signed in on other devices.
                        Sign them out so only this one stays signed in: each will need the new password and an emailed code.
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap justify-end gap-sm">
                <x-button type="button" variant="secondary" x-on:click="open = false">No, keep them</x-button>
                <form method="POST" action="{{ route('security.after-password-change') }}">
                    @csrf
                    <x-button x-init="$el.focus()">Yes, sign them out</x-button>
                </form>
            </div>
        </div>
    </div>
</div>
