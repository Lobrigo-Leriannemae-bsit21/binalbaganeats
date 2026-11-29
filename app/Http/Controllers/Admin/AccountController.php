<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePasswordRequest;
use App\Http\Requests\Customer\ProfileUpdateRequest;
use App\Services\AccountSecurityService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The signed-in administrator's own account. Nothing here takes a user id from the browser. */
class AccountController extends Controller
{
    public function __construct(private readonly AccountSecurityService $security)
    {
    }

    public function profile(Request $request): View
    {
        return view('admin.account.profile', ['user' => $request->user()]);
    }

    public function updateProfile(ProfileUpdateRequest $request): RedirectResponse
    {
        // Only the validated name and phone are saved. Email, role and status are never accepted.
        $request->user()->update($request->validated());

        return redirect()->route('admin.profile')->with('success', 'Your profile was updated.');
    }

    public function password(): View
    {
        return view('admin.account.password');
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $this->security->changePassword($request->user(), $request->validated('password'), $request);

        return redirect()->route('admin.password')
            ->with('success', 'Your password was changed. Other devices were signed out.');
    }

    public function settings(Request $request): View
    {
        return view('admin.account.settings', ['user' => $request->user()]);
    }
}