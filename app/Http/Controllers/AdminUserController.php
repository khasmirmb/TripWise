<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Accounts and roles. Every route here is behind can:users. */
class AdminUserController extends Controller
{
    public function addUserForm()
    {
        return view('admin.users.crud.form', ['account' => null, 'pages' => $this->pages()]);
    }

    public function createUser(Request $request)
    {
        $user = $this->save($request, new User());

        return redirect()->route('admin.user')->with('success', "$user->firstname $user->lastname can now sign in as {$user->role()['label']}.");
    }

    public function editUserForm(User $user)
    {
        return view('admin.users.crud.form', ['account' => $user, 'pages' => $this->pages()]);
    }

    /** Address of every back-office page => the roles (users.type) its own `can:` middleware lets in. */
    private function pages(): array
    {
        $pages = [];

        foreach (Route::getRoutes() as $route) {
            // A page with a required {parameter} is never a menu entry; an optional {parameter?} may be
            if (! Str::startsWith((string) $route->getName(), 'admin.') || ! in_array('GET', $route->methods()) || preg_match('/\{[^?}]+\}/', $route->uri())) {
                continue;
            }

            $abilities = collect($route->gatherMiddleware())->filter(fn ($name) => is_string($name) && Str::startsWith($name, 'can:'))
                ->map(fn ($name) => Str::after($name, 'can:'));

            $pages[route($route->getName())] = collect(array_keys(User::ROLES))
                ->filter(fn ($type) => Gate::forUser((new User())->forceFill(['type' => $type]))->check($abilities))
                ->values()->all();
        }

        return $pages;
    }

    public function updateUser(Request $request, User $user)
    {
        $user = $this->save($request, $user);

        return redirect()->route('admin.user')->with('success', "Changes to $user->firstname $user->lastname saved.");
    }

    public function deleteUser(User $user)
    {
        if (Auth::id() === $user->id) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        $deleted = DB::transaction(function () use ($user) {
            if ($this->isLastAdministrator($user)) {
                return false;
            }

            return $user->delete();
        });

        if (! $deleted) {
            return back()->with('error', 'The last administrator cannot be deleted.');
        }

        $this->deletePhoto($user->image);

        return redirect()->route('admin.user')->with('success', "The account of $user->firstname $user->lastname was deleted.");
    }

    /** One set of rules for a new account and for an existing one. */
    private function save(Request $request, User $user): User
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }

        $own = Auth::id() === $user->id;

        $data = $request->validate([
            'type' => [Rule::requiredIf(! $own), 'integer', Rule::in(array_keys(User::ROLES))],
            'firstname' => 'required|string|max:255',
            'middlename' => 'nullable|string|max:255',
            'lastname' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'regex:/^09\d{9}$/'],
            'address' => 'nullable|string|max:255',
            'password' => [$user->exists ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
            'image' => 'nullable|image|mimes:jpeg,png,jpg|max:5120',
        ], [
            'type.required' => 'Choose a role.',
            'type.in' => 'Choose one of the listed roles.',
            'phone.regex' => 'Use an 11-digit mobile number that starts with 09.',
        ]);

        $type = (int) ($data['type'] ?? $user->getRawOriginal('type'));

        if ($own && $type !== (int) $user->getRawOriginal('type')) {
            throw ValidationException::withMessages(['type' => 'You cannot change your own role. Ask another administrator.']);
        }

        $oldPhoto = $user->image;

        DB::transaction(function () use ($request, $user, $data, $type) {
            if ($type !== 1 && $this->isLastAdministrator($user)) {
                throw ValidationException::withMessages(['type' => 'This is the last administrator. Make someone else an administrator first.']);
            }

            $user->forceFill([
                'type' => $type,
                'firstname' => ucwords($data['firstname']),
                'middlename' => isset($data['middlename']) ? ucwords($data['middlename']) : null,
                'lastname' => ucwords($data['lastname']),
                'email' => $data['email'],
                'phone_number' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
            ]);

            if (isset($data['password'])) {
                $user->password = Hash::make($data['password']);
                $user->setRememberToken(Str::random(60)); // "Remember me" cookies on other devices stop working
            }

            if ($photo = $request->file('image')) {
                // Random name, extension from the content: it cannot be guessed, overwrite another photo or run as a script
                $user->image = $photo->hashName();
                $photo->move(public_path('profile'), $user->image);
            }

            $user->save();
        });

        if ($user->image !== $oldPhoto) {
            $this->deletePhoto($oldPhoto);
        }

        if ($own && isset($data['password'])) {
            Auth::login($user); // the person who changed it stays signed in here
        }

        return $user;
    }

    /** Call inside a transaction: locks the administrators, so two of them cannot remove each other at the same moment. */
    private function isLastAdministrator(User $user): bool
    {
        $administrators = User::where('type', 1)->lockForUpdate()->pluck('id');

        return $administrators->contains($user->id) && $administrators->count() === 1;
    }

    private function deletePhoto(?string $photo): void
    {
        // default.png is the stand-in the sidebar shows for everyone without a photo
        if ($photo && $photo !== 'default.png') {
            File::delete(public_path('profile/' . basename($photo)));
        }
    }
}
