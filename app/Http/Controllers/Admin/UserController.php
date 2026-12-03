<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    /**
     * Display a listing of all users.
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'company_id' => ['nullable', 'integer', 'min:1'],
            'role' => ['nullable', 'in:owner,admin,member'],
            'is_super_admin' => ['nullable', 'in:0,1'],
            'search' => ['nullable', 'string', 'max:160'],
        ]);
        $query = User::with('company');
        foreach (['company_id', 'role', 'is_super_admin'] as $name) {
            if (isset($filters[$name])) {
                $query->where($name, $filters[$name]);
            }
        }
        if (($search = trim($filters['search'] ?? '')) !== '') {
            $query->where(fn ($matches) => $matches->whereLike('name', '%'.$search.'%')
                ->orWhereLike('email', '%'.$search.'%'));
        }
        $users = $query->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
        $companies = Company::orderBy('name')->get(['id', 'name']);

        return view('admin.users.index', compact('users', 'companies', 'filters'));
    }

    /**
     * Show the form for editing a user.
     */
    public function edit(User $user)
    {
        $companies = Company::orderBy('name')->get();
        return view('admin.users.edit', compact('user', 'companies'));
    }

    /**
     * Update the specified user.
     */
    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            'company_id' => 'nullable|exists:companies,id',
            'role' => 'required|in:owner,admin,member',
            'is_super_admin' => 'boolean',
            'password' => 'nullable|string|min:8',
        ]);

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'company_id' => $validated['company_id'],
            'role' => $validated['role'],
            'is_super_admin' => $request->boolean('is_super_admin'),
        ];

        if (!empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $user->update($updateData);

        return redirect()->route('admin.users.index')
            ->with('success', "Ο χρήστης «{$user->name}» ενημερώθηκε επιτυχώς.");
    }

    /**
     * Impersonate a user.
     */
    public function impersonate(User $user)
    {
        // Can't impersonate yourself
        if ($user->id === Auth::id()) {
            return back()->with('error', 'Δεν μπορείτε να συνδεθείτε ως ο εαυτός σας.');
        }

        // Can't impersonate another super admin
        if ($user->is_super_admin) {
            return back()->with('error', 'Δεν μπορείτε να συνδεθείτε ως άλλος super admin.');
        }

        // Store original user ID in session
        session()->put('impersonator_id', Auth::id());
        session()->put('impersonator_name', Auth::user()->name);

        // Log in as the target user
        Auth::login($user);

        return redirect()->route('dashboard')
            ->with('success', "Είστε πλέον συνδεδεμένοι ως {$user->name}.");
    }

    /**
     * Stop impersonating and return to original user.
     */
    public function stopImpersonating()
    {
        $impersonatorId = session()->get('impersonator_id');

        if (!$impersonatorId) {
            return redirect()->route('dashboard')
                ->with('error', 'Δεν είστε συνδεδεμένοι ως άλλος χρήστης.');
        }

        $originalUser = User::find($impersonatorId);

        if (!$originalUser) {
            return redirect()->route('dashboard')
                ->with('error', 'Ο αρχικός χρήστης δεν βρέθηκε.');
        }

        // Clear impersonation session
        session()->forget('impersonator_id');
        session()->forget('impersonator_name');

        // Log back in as original user
        Auth::login($originalUser);

        return redirect()->route('admin.users.index')
            ->with('success', 'Επιστρέψατε στον δικό σας λογαριασμό.');
    }
}
