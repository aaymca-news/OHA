{{--
    Privacy and data protection (decided 29 Nov 2026): open to everyone, signed in or not,
    linked from the foot of every page. Until AAYMCA approves its privacy notice and data
    protection policy, it says they are under review; the approved text goes here then.
--}}
<x-dynamic-component :component="auth()->check() ? 'layouts.app' : 'layouts.guest'" title="Privacy and data protection">
    <div @class(['flex flex-col items-start gap-md', 'max-w-[40rem] rounded-2xl border border-[#e7e5e0] bg-surface-container-lowest p-lg' => auth()->check()])>
        <span class="grid size-12 place-items-center rounded-xl bg-[#fdecee] text-brand-red-ink" aria-hidden="true">
            <span class="material-symbols-outlined text-[1.625rem]">policy</span>
        </span>
        <h2 class="text-[1.25rem] font-bold text-on-surface">Policies under review</h2>
        <p class="text-[0.9375rem] text-on-surface-variant">
            AAYMCA’s privacy notice and data protection policy for this platform are being reviewed. They will be published on this page once they are approved.
        </p>
        <p class="text-[0.9375rem] text-on-surface-variant">
            If you have a question about your information in the meantime, please ask a Technical Administrator at AAYMCA.
        </p>
    </div>
</x-dynamic-component>
