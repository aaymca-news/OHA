{{--
    Signing out after 30 minutes without activity (decided 29 Nov 2026), for whoever did not
    tick "Keep me signed in". Two minutes before, a warning with a countdown; then the
    sign-in page. Activity in any tab of the site counts. Timer: idleSignOut in app.js.
    On the demo site too (29 Nov 2026): a visitor is signed out of their demo, to its front page.
--}}
@php
    $idle = (int) config('oha.sign_in.idle_minutes');
    $settings = [
        'idleSeconds' => $idle * 60,
        'warnSeconds' => (int) config('oha.sign_in.warn_seconds'),
        'keepAliveUrl' => route('session.keep-alive'),
        'signOutUrl' => route('session.idle-sign-out'),
        // A demo visitor goes back to the demo's front page, signed out of their demo.
        'signInUrl' => \App\Http\Controllers\IdleSessionController::demoVisitor() ? route('home') : route('login'),
        'token' => csrf_token(),
    ];
@endphp
<div x-data="idleSignOut(@js($settings))" x-on:keydown.escape.window="warning ? stay() : null">
    <div x-show="warning" x-cloak x-transition.opacity class="fixed inset-0 z-50 grid place-items-center bg-primary/40 p-md">
        <div role="alertdialog" aria-modal="true" aria-labelledby="idle-title" aria-describedby="idle-text"
             class="w-full max-w-[26rem] rounded-2xl border border-[#e7e5e0] bg-surface-container-lowest p-lg shadow-[0_12px_40px_rgba(20,20,20,0.18)] flex flex-col gap-md">
            <div class="flex items-start gap-sm">
                <span class="grid size-10 flex-none place-items-center rounded-xl bg-[#fdecee] text-brand-red-ink" aria-hidden="true">
                    <span class="material-symbols-outlined text-[1.375rem]">timer</span>
                </span>
                <div class="flex flex-col gap-xs min-w-0">
                    <h2 id="idle-title" class="text-[1.125rem] font-bold text-on-surface">Are you still there?</h2>
                    <p id="idle-text" class="text-[0.9375rem] text-on-surface-variant">
                        There has been no activity for a while. To keep your account safe, you will be signed out in
                        <strong class="text-on-surface tabular-nums" x-text="countdown" aria-live="polite">2:00</strong>.
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap justify-end gap-sm">
                <x-button type="button" variant="secondary" x-on:click="signOut()">Sign out now</x-button>
                <x-button type="button" x-ref="stay" x-on:click="stay()">Stay signed in</x-button>
            </div>
        </div>
    </div>
</div>
