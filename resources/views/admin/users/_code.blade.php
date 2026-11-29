{{--
    One emailed code still usable (decided 29 Nov 2026), in Users & Roles' "Sign-in codes" and
    on the person's own page: who, what for, when sent and how long it still works, whether
    the email went, and the code itself once "Show code" is pressed (own password first; the
    person is emailed that it was viewed). Expects $code (with user.movement), $from ("list"
    or "user") and $person (show the person's name: true on the list).
--}}
@php
    $sent = $code->created_at->copy()->setTimezone(config('oha.timezone'));
    $left = max(1, (int) ceil(now()->diffInSeconds($code->expires_at, true) / 60));
    $revealed = session('revealed_code');
    $shown = is_array($revealed) && ($revealed['id'] ?? null) === $code->id ? (string) $revealed['digits'] : null;
@endphp
<div class="flex flex-wrap items-center gap-x-md gap-y-sm">
    @if ($person)
        <div class="flex-[999_1_14rem] min-w-0 flex flex-col gap-[2px]">
            <a href="{{ route('admin.users.edit', $code->user) }}" class="text-[0.9375rem] font-semibold hover:underline">{{ $code->user->name }}</a>
            <span class="text-[0.8125rem] text-on-surface-variant break-words">{{ $code->user->role->label() }}{{ $code->user->movement ? ' · '.$code->user->movement->name : '' }}</span>
        </div>
    @endif
    <div class="flex-[1_1_14rem] min-w-0 flex flex-col gap-[2px] text-[0.8125rem]">
        <span class="font-semibold">{{ $code->purposeLabel() }}</span>
        <span class="text-on-surface-variant">Sent at {{ $sent->format('H:i') }} (Nairobi) · works {{ $left }} more {{ $left === 1 ? 'minute' : 'minutes' }}</span>
    </div>
    <div class="flex-[1_1_10rem] min-w-0 flex flex-col gap-[2px]">
        @if ($code->mail_status === 'failed')
            <x-status-pill tone="critical">Email failed</x-status-pill>
            @if ($code->mail_error)
                <span class="text-[0.75rem] text-on-surface-variant break-words">{{ \Illuminate\Support\Str::limit($code->mail_error, 120) }}</span>
            @endif
        @else
            <x-status-pill tone="good">Email sent</x-status-pill>
        @endif
    </div>
    @if ($shown !== null)
        <span class="rounded-lg bg-[#f2f1ee] px-[12px] py-[6px] text-[1.25rem] font-bold tabular-nums tracking-[0.2em]" aria-label="The code: {{ implode(' ', str_split($shown)) }}">{{ substr($shown, 0, 3) }} {{ substr($shown, 3) }}</span>
    @else
        <x-row-action :href="route('admin.users.codes.show', ['signInCode' => $code, 'from' => $from])">
            <span class="material-symbols-outlined text-[1.125rem]" aria-hidden="true">visibility</span>Show code<span class="sr-only">: {{ $code->user->name }}</span>
        </x-row-action>
    @endif
</div>
