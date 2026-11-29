<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Users\ChangeUserRole;
use App\Actions\Users\DeleteUser;
use App\Actions\Users\InviteUser;
use App\Actions\Users\SetAccessEnd;
use App\Actions\Users\SetUserActive;
use App\Actions\Users\UnlockUser;
use App\Actions\Users\UpdateUser;
use App\Demo\DemoVisitor;
use App\Demo\Sandboxes;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\InviteUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Movement;
use App\Models\SignInCode;
use App\Models\User;
use App\Notifications\SignInCodeViewedNotice;
use App\Support\AccessReview;
use App\Support\Audit;
use App\Support\DateFormats;
use App\Support\SystemHealth;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Users & Roles: the Administrators' screen. Every change goes through the same
 * actions (and so the same rules) as anywhere else; the routes only let
 * Administrators in, and only a Super Administrator manages the Administrators.
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->query('show', 'secretariat');

        // The demo's showcase: its Super Administrator also sees who has registered for a demo.
        $seesVisitors = Sandboxes::showcase() && $request->user()?->isSuperAdmin();
        if ($filter === 'visitors') {
            abort_unless($seesVisitors, 404);

            return view('admin.users.index', [
                'filter' => $filter,
                'seesVisitors' => true,
                'visitors' => DemoVisitor::query()->orderByDesc('created_at')->paginate(config('oha.per_page'))->withQueryString(),
                'liveDemos' => Sandboxes::all(),
                'health' => SystemHealth::check(),
            ]);
        }

        // The emailed codes still usable (29 Nov 2026), of the people this Administrator manages.
        if ($filter === 'codes') {
            abort_if((bool) config('oha.demo'), 404);

            return view('admin.users.index', [
                'filter' => $filter,
                'seesVisitors' => $seesVisitors,
                'codes' => SignInCode::query()->usable()->with('user.movement')->latest('id')->get()
                    ->filter(fn (SignInCode $code) => Gate::forUser($request->user())->allows('administer', $code->user))->values(),
                'health' => SystemHealth::check(),
            ]);
        }

        $users = User::query()
            ->with(['assignedMovements:id,name', 'movement:id,name'])
            // Deleted accounts are gone from here (their rows stay for the audit trail).
            ->whereNull('deleted_at')
            // "boards": each National Movement's own users, its Board Chairperson and National General Secretary.
            ->when($filter === 'boards', fn ($q) => $q->whereIn('role', [Role::Board, Role::Ngs]), fn ($q) => $q->whereNotIn('role', [Role::Board, Role::Ngs]))
            ->orderByDesc('active')->orderBy('name')->orderBy('id')
            ->paginate(config('oha.per_page'))->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'filter' => $filter,
            'seesVisitors' => $seesVisitors,
            'health' => SystemHealth::check(),
            // Yearly access reviews due or overdue, and sign-ins paused (29 Nov 2026).
            'reviewsDue' => $filter === 'boards' ? AccessReview::due()->count() : 0,
        ]);
    }

    public function create(Request $request): View
    {
        // The demo has everyone already: no invitations there.
        abort_if((bool) config('oha.demo'), 404);

        return view('admin.users.create', ['movements' => $this->movements(), 'roles' => $this->grantable($request->user())]);
    }

    public function store(InviteUserRequest $request, InviteUser $invite): RedirectResponse
    {
        $data = $request->validated();

        $user = $invite->handle(
            $request->user(),
            $data['name'],
            $data['email'],
            Role::from($data['role']),
            $data['title'] ?? null,
            [],
            isset($data['board_movement_id']) ? Movement::query()->findOrFail($data['board_movement_id']) : null,
            ($data['chair_mode'] ?? null) === 'replace' || (bool) ($data['confirm_replace'] ?? false),
            $data['access_ends_on'] ?? null,
        );

        return redirect()->route('admin.users.edit', $user)->with('status', "Invitation sent to {$user->email}.");
    }

    public function edit(Request $request, User $user): View
    {
        return view('admin.users.edit', [
            'target' => $user->load('assignedMovements:id,name,slug', 'movement'),
            'movements' => $this->movements(),
            'roles' => $this->grantable($request->user()),
            'canAdminister' => Gate::forUser($request->user())->allows('administer', $user),
            'codes' => SignInCode::query()->usable()->where('user_id', $user->id)->with('user.movement')->latest('id')->get(),
        ]);
    }

    /**
     * Shows one emailed code to a Technical Administrator or the Super Administrator, to help
     * someone it did not reach (decided 29 Nov 2026). Their own password first (the route),
     * every view recorded, and the person emailed that it was viewed.
     */
    public function showCode(Request $request, SignInCode $signInCode): RedirectResponse
    {
        $target = $signInCode->user;
        Gate::authorize('administer', $target);
        $back = $request->query('from') === 'user' ? route('admin.users.edit', $target) : route('admin.users.index', ['show' => 'codes']);

        if (! $signInCode->isUsable()) {
            return redirect($back)->withErrors(['action' => 'This code no longer works: it was used, it expired, or it was typed wrong too many times. '.$target->name.' can send themselves a new one.']);
        }

        Audit::record($request->user(), 'auth.code_viewed', $target, payload: ['purpose' => $signInCode->purpose, 'code' => $signInCode->id]);
        $target->notify(new SignInCodeViewedNotice($request->user()->name, mb_strtolower($signInCode->purposeLabel()), now()));

        return redirect($back)->with('revealed_code', ['id' => $signInCode->id, 'digits' => $signInCode->code]);
    }

    public function update(UpdateUserRequest $request, User $user, UpdateUser $update): RedirectResponse
    {
        $data = $request->validated();

        // Who assesses what is handed out on the Assessments page, not here.
        $update->handle($request->user(), $user, $data['name'], $data['email'], $data['title'] ?? null, null);

        return back()->with('status', 'Details saved.');
    }

    public function updateRole(Request $request, User $user, ChangeUserRole $change): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::enum(Role::class)],
            'board_movement_id' => ['nullable', 'required_if:role,board,ngs', 'integer', 'exists:movements,id'],
            'confirm_replace' => ['boolean'],
        ]);

        $change->handle($request->user(), $user, Role::from($data['role']),
            isset($data['board_movement_id']) ? Movement::query()->findOrFail($data['board_movement_id']) : null,
            (bool) ($data['confirm_replace'] ?? false));

        return back()->with('status', "{$user->name} is now {$user->refresh()->role->label()}.");
    }

    /** Deletes a deactivated account; its name stays in the audit trail. */
    public function destroy(Request $request, User $user, DeleteUser $delete): RedirectResponse
    {
        $name = $user->name;
        $delete->handle($request->user(), $user);

        return redirect()->route('admin.users.index')
            ->with('status', "{$name}’s account is deleted. Their name stays in the audit trail, on what they did.");
    }

    public function deactivate(Request $request, User $user, SetUserActive $setActive): RedirectResponse
    {
        $setActive->handle($request->user(), $user, false);

        return back()->with('status', "{$user->name} is deactivated and has been signed out.");
    }

    public function reactivate(Request $request, User $user, SetUserActive $setActive): RedirectResponse
    {
        $setActive->handle($request->user(), $user, true);

        return back()->with('status', "{$user->name} is active again.");
    }

    /** A National General Secretary's or Board Chairperson's last day of access; empty clears it. */
    public function accessEnd(Request $request, User $user, SetAccessEnd $setAccessEnd): RedirectResponse
    {
        $data = $request->validate(['access_ends_on' => ['nullable', 'date']]);
        $lastDay = isset($data['access_ends_on']) ? CarbonImmutable::parse($data['access_ends_on']) : null;
        $setAccessEnd->handle($request->user(), $user, $lastDay);

        return back()->with('status', $lastDay !== null
            ? "{$user->name}’s access ends after {$lastDay->format(DateFormats::DAY)}."
            : "{$user->name}’s access no longer has an end date.");
    }

    /**
     * The yearly access review (29 Nov 2026): "Still in role" confirms a National General
     * Secretary or Board Chairperson for another year, and restores a paused sign-in.
     */
    public function confirmAccess(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('administer', $user);
        abort_unless($user->role->isMovementRole(), 404);
        $wasSuspended = $user->isSuspended();
        AccessReview::confirm($request->user(), $user);

        return back()->with('status', $wasSuspended
            ? "{$user->name} is confirmed, and can sign in again."
            : "{$user->name} is confirmed for another year.");
    }

    /** Unlocks an account locked after repeated failed sign-ins, before its time is up. */
    public function unlock(Request $request, User $user, UnlockUser $unlock): RedirectResponse
    {
        $unlock->handle($request->user(), $user);

        return back()->with('status', "{$user->name} can sign in again.");
    }

    public function resendInvitation(Request $request, User $user, InviteUser $invite): RedirectResponse
    {
        $invite->resend($user, $request->user());

        return back()->with('status', "A new invitation has been sent to {$user->email}.");
    }

    /**
     * The roles this person may give: everything for a Super Administrator, and
     * Staff and the two National Movement roles for an Administrator.
     *
     * @return list<Role>
     */
    private function grantable(User $actor): array
    {
        return array_values(array_filter(Role::cases(), fn (Role $role) => Gate::forUser($actor)->allows('grantRole', [User::class, $role])));
    }

    /**
     * @return Collection<int, Movement>
     */
    private function movements()
    {
        return Movement::query()
            ->with(['zone:id,name', 'chair:id,name,movement_id,email_verified_at', 'generalSecretary:id,name,movement_id,email_verified_at'])
            ->orderBy('name')->get(['id', 'name', 'zone_id']);
    }
}
