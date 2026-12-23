<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Services\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog
    ) {}

    public function edit(Request $request): View
    {
        $user = $request->user()->load('roles.permissions');

        return view('profile.edit', [
            'user' => $user,
        ]);
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();

        $user->update([
            'password' => $request->validated('password'),
        ]);

        $this->activityLog->log(
            action: 'profile.password_updated',
            subject: $user,
            description: "{$user->name} updated their password.",
            actor: $user,
        );

        return back()->with('success', 'Your password has been updated.');
    }
}
