<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function create(): View
    {
        return $this->form(new User, false);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');
        unset($data['password_confirmation']);

        $user = User::create($data);
        ActivityLog::record('admin.user.created', 'created user **'.Str::limit($user->name, 120).'**', $user);

        return $this->toList('User created.');
    }

    public function edit(User $user): View
    {
        return $this->form($user, true);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $data['is_active'] = $request->boolean('is_active');
        unset($data['password_confirmation']);
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        if ($user->is($request->user()) && (! $data['is_active'] || $data['role'] !== 'administrator')) {
            return back()->withInput()->withErrors(['user' => 'You cannot deactivate or remove your own administrator access.']);
        }

        if ($user->isAdministrator() && $user->is_active && (! $data['is_active'] || $data['role'] !== 'administrator')
            && ! User::where('role', 'administrator')->where('is_active', true)->where('id', '<>', $user->id)->exists()) {
            return back()->withInput()->withErrors(['user' => 'At least one active administrator must remain.']);
        }

        $user->fill($data);
        $changed = array_keys($user->getDirty());
        $user->save();
        ActivityLog::record('admin.user.updated', 'updated user **'.Str::limit($user->name, 120).'**', $user, ['fields' => $changed]);

        return $this->toList('User updated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return $this->toList(errors: ['user' => 'You cannot delete your own account.']);
        }

        if ($user->isAdministrator() && $user->is_active
            && ! User::where('role', 'administrator')->where('is_active', true)->where('id', '<>', $user->id)->exists()) {
            return $this->toList(errors: ['user' => 'The last active administrator cannot be deleted.']);
        }

        ActivityLog::record('admin.user.deleted', 'deleted user **'.Str::limit($user->name, 120).'**', $user);
        $user->delete();

        return $this->toList('User deleted.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:12', 'confirmed'],
            'password_confirmation' => [$user ? 'nullable' : 'required', 'string'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'job_title' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function form(User $user, bool $editing): View
    {
        return view('admin.form', [
            'resource' => 'users',
            'resourceLabel' => 'User',
            'record' => $user,
            'editing' => $editing,
            'heading' => $editing ? 'Edit user' : 'Create user',
            'indexUrl' => route('admin.index', ['tab' => 'users'], false),
            'storeUrl' => route('admin.users.store', [], false),
            'updateUrl' => $editing ? route('admin.users.update', $user, false) : null,
            'roles' => User::ROLES,
        ]);
    }

    private function toList(?string $message = null, array $errors = []): RedirectResponse
    {
        $redirect = redirect()->route('admin.index', ['tab' => 'users']);
        if ($message) {
            $redirect->with('status', $message);
        }
        if ($errors) {
            $redirect->withErrors($errors);
        }

        return $redirect;
    }
}
