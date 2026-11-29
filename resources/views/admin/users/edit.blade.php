<x-layouts.app :title="$target->name">
    <p class="text-[0.875rem] text-on-surface-variant -mt-sm">
        {{ $target->role->label() }}{{ $target->movement ? ' · '.$target->movement->name : '' }}
        · @if ($target->isDeleted()) Deleted {{ $target->deleted_at->asDay() }} @elseif (! $target->active) Deactivated @elseif ($target->isSuspended()) Paused: yearly review not answered @elseif ($target->isLocked()) Locked @elseif ($target->isInvitationPending()) Invitation pending @else Active @endif
        @if ($target->access_ends_on && $target->active) · Access ends after {{ $target->access_ends_on->asDay() }} @endif
    </p>

    @unless ($canAdminister)
        <x-callout tone="neutral">{{ Gate::inspect('administer', $target)->message() }}</x-callout>
    @endunless

    <div class="grid lg:grid-cols-2 gap-md items-start">
        {{-- Details --}}
        @if ($canAdminister)
            <x-card title="Details" padding="lg" class="lg:col-span-2">
                <form method="POST" action="{{ route('admin.users.update', $target) }}" class="flex flex-col gap-md">
                    @csrf
                    @method('PUT')
                    <div class="grid sm:grid-cols-3 gap-md">
                        <x-input name="name" label="Full name" :value="$target->name" required />
                        <x-input name="email" label="Email" type="email" :value="$target->email" required />
                        <x-input name="title" label="Job title" :value="$target->title" />
                    </div>
                    <x-button class="self-start">Save details</x-button>
                    @if ($target->isAssessor())
                        <div class="border-t border-surface-container pt-md">
                            @include('admin.users._assignments')
                        </div>
                    @endif
                </form>
            </x-card>
        @endif

        {{-- Role --}}
        @can('changeRole', $target)
            <x-card title="Role" padding="lg">
                <form method="POST" action="{{ route('admin.users.role', $target) }}" x-data="{ role: '{{ $target->role->value }}' }" class="flex flex-col gap-md">
                    @csrf
                    @method('PUT')
                    <x-select name="role" x-model="role" aria-label="Role"
                              :hint="config('oha.demo') ? 'On the demo, the Super Administrator role is the showcase’s own: it is not given here.' : (auth()->user()->isSuperAdmin() ? null : 'Only the Super Administrator gives the Technical Administrator and Super Administrator roles.')">
                        {{-- On the demo, every role is shown; those that cannot be given are greyed out. --}}
                        @foreach (config('oha.demo') ? \App\Enums\Role::cases() : $roles as $role)
                            <option value="{{ $role->value }}" @disabled(! in_array($role, $roles, true))>{{ $role->label() }}{{ in_array($role, $roles, true) ? '' : ' (not given here)' }}</option>
                        @endforeach
                    </x-select>
                    @foreach (['board' => 'chair', 'ngs' => 'generalSecretary'] as $value => $relation)
                        @php($roleLabel = \App\Enums\Role::from($value)->label())
                        <div x-show="role === '{{ $value }}'" x-cloak class="flex flex-col gap-sm">
                            <x-select name="board_movement_id" x-bind:disabled="role !== '{{ $value }}'" :placeholder="$roleLabel.' of which movement…'" :aria-label="$roleLabel.' of which movement'">
                                @foreach ($movements as $movement)
                                    @php($now = $movement->{$relation})
                                    <option value="{{ $movement->id }}" @selected($target->movement_id === $movement->id)>{{ $movement->name }}{{ $now && $now->id !== $target->id ? ' (now: '.$now->name.')' : '' }}</option>
                                @endforeach
                            </x-select>
                            <label class="flex items-start gap-sm text-[0.875rem]">
                                <input type="hidden" name="confirm_replace" value="0" :disabled="role !== '{{ $value }}'">
                                <input type="checkbox" name="confirm_replace" value="1" class="mt-1" :disabled="role !== '{{ $value }}'">
                                <span>If the movement already has a {{ $roleLabel }}, replace them (their account is deactivated).</span>
                            </label>
                        </div>
                    @endforeach
                    <x-button class="self-start">Change role</x-button>
                </form>
            </x-card>
        @else
            <x-card title="Role" padding="lg">
                <p class="text-[0.875rem] text-on-surface-variant">{{ Gate::inspect('changeRole', $target)->message() }}</p>
            </x-card>
        @endcan

        {{-- The yearly access review: a National General Secretary or Board Chairperson only (29 Nov 2026). --}}
        @if ($canAdminister && $target->role->isMovementRole() && $target->active && ! $target->isDeleted())
            @php($dueOn = $target->accessReviewDueOn())
            @php($isDue = $dueOn !== null && $dueOn->lte(now(config('oha.timezone'))->startOfDay()))
            <x-card title="Yearly access review" padding="lg">
                <div class="flex flex-col gap-md">
                    @if ($target->isSuspended())
                        <x-callout tone="critical" icon="pause_circle">
                            Sign-in paused on {{ $target->access_suspended_at->asDay() }}: this year’s review was not answered within {{ \App\Support\AccessReview::GRACE_DAYS }} days. If they are still in the role, confirm them to restore it. If they have left, deactivate the account.
                        </x-callout>
                    @elseif ($isDue)
                        <x-callout tone="warning" icon="event_busy">
                            Due since {{ $dueOn->asDay() }}. Confirm they are still in the role before {{ $dueOn->copy()->addDays(\App\Support\AccessReview::GRACE_DAYS)->asDay() }}, or their sign-in is paused then.
                        </x-callout>
                    @endif
                    <p class="text-[0.875rem] text-on-surface-variant">
                        {{ $target->access_reviewed_at ? 'Last confirmed '.$target->access_reviewed_at->asDay().'.' : 'Not confirmed yet: counted from when they joined.' }}
                        @unless ($isDue || $target->isSuspended()) Next review due {{ $dueOn?->asDay() }}. @endunless
                    </p>
                    <form method="POST" action="{{ route('admin.users.access-review', $target) }}">
                        @csrf
                        <x-button :variant="$isDue || $target->isSuspended() ? 'primary' : 'secondary'" icon="verified_user">Still in role</x-button>
                    </form>
                </div>
            </x-card>
        @endif

        {{-- Last day of access: a National General Secretary or Board Chairperson only (29 Nov 2026). --}}
        @if ($canAdminister && $target->role->isMovementRole() && $target->active && ! $target->isDeleted())
            <x-card title="Last day of access" padding="lg">
                <form method="POST" action="{{ route('admin.users.access-end', $target) }}" class="flex flex-col gap-md">
                    @csrf
                    @method('PUT')
                    <p class="text-[0.875rem] text-on-surface-variant">
                        @if ($target->access_ends_on)
                            Their access ends after <strong class="text-on-surface">{{ $target->access_ends_on->asDay() }}</strong>: the next day they are signed out and their account is deactivated by itself.
                        @else
                            No end date. If they are leaving, for example resigning in March, set their last day and their access ends by itself after it.
                        @endif
                    </p>
                    <x-input name="access_ends_on" type="date" label="Last day" :value="old('access_ends_on', $target->access_ends_on?->toDateString())"
                             :min="now(config('oha.timezone'))->toDateString()" wrap="sm:max-w-[16rem]" />
                    <x-button class="self-start">Save the last day</x-button>
                </form>
                @if ($target->access_ends_on)
                    <form method="POST" action="{{ route('admin.users.access-end', $target) }}" class="mt-sm">
                        @csrf
                        @method('PUT')
                        <x-button variant="link">Remove the end date</x-button>
                    </form>
                @endif
            </x-card>
        @endif

        {{-- Their emailed codes still usable, to help when one did not reach them (29 Nov 2026). --}}
        @if ($canAdminister && ! config('oha.demo') && ! $target->isDeleted())
            <x-card title="Sign-in code" padding="lg" class="lg:col-span-2">
                <div class="flex flex-col gap-md">
                    @forelse ($codes as $code)
                        @include('admin.users._code', ['code' => $code, 'from' => 'user', 'person' => false])
                    @empty
                        <p class="text-[0.875rem] text-on-surface-variant">No code is waiting for {{ $target->name }} right now. One shows here for the {{ config('oha.sign_in.code_minutes') }} minutes it works, if they sign in on a new device or forget their password.</p>
                    @endforelse
                    @if ($codes->isNotEmpty())
                        <p class="text-[0.8125rem] text-on-surface-variant">Before sharing a code, make sure it is really them, for example by phone on a number you already have. Showing it asks for your own password, is recorded, and {{ $target->name }} is emailed that you viewed it.</p>
                    @endif
                </div>
            </x-card>
        @endif

        {{-- Account --}}
        @if ($canAdminister)
            <x-card title="Account" padding="lg">
                @if ($target->isLocked())
                    {{-- Locked after repeated failed sign-ins (AccountLock): unlock once they have called to say it was them. --}}
                    <x-callout tone="warning" icon="lock" class="mb-md">
                        Locked after {{ config('oha.sign_in.lock_after') }} failed sign-ins, for {{ max(1, (int) ceil(now()->diffInSeconds($target->locked_until, true) / 60)) }} more minutes. Unlock it once you know it was them.
                    </x-callout>
                @endif
                <div class="flex flex-wrap gap-sm">
                    @if ($target->isLocked())
                        <form method="POST" action="{{ route('admin.users.unlock', $target) }}">
                            @csrf
                            <x-button variant="secondary" icon="lock_open">Unlock</x-button>
                        </form>
                    @endif
                    @if ($target->isInvitationPending() && $target->active && ! config('oha.demo'))
                        <form method="POST" action="{{ route('admin.users.invitation', $target) }}">
                            @csrf
                            <x-button variant="secondary">Send a new invitation</x-button>
                        </form>
                    @endif
                    @if ($target->id !== auth()->id() && \App\Demo\DemoPeople::isBuiltIn($target))
                        {{-- The demo site only: its own people stay, for every visitor to choose from. --}}
                        <p class="text-[0.875rem] text-on-surface-variant">On the demo, {{ $target->name }} is one of the people every visitor chooses from, so this account cannot be deactivated or deleted.</p>
                    @elseif ($target->id !== auth()->id())
                        @if ($target->active)
                            <form method="POST" action="{{ route('admin.users.deactivate', $target) }}">
                                @csrf
                                <x-button variant="danger">Deactivate</x-button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.users.reactivate', $target) }}">
                                @csrf
                                <x-button variant="secondary">Reactivate</x-button>
                            </form>
                            <x-confirm-form :action="route('admin.users.destroy', $target)" method="DELETE"
                                            :confirm="'Delete '.$target->name.'’s account? It leaves Users & Roles for good and its email is freed. Their name stays in the audit trail, on what they did.'">
                                <x-button variant="danger" icon="delete">Delete the account</x-button>
                            </x-confirm-form>
                        @endif
                    @endif
                </div>
                <p class="text-[0.8125rem] text-on-surface-variant">A deactivated user is signed out at once and can be reactivated. Deleting a deactivated account removes it from Users & Roles and frees its email; its name stays in the audit trail.</p>
            </x-card>
        @endif
    </div>
</x-layouts.app>
