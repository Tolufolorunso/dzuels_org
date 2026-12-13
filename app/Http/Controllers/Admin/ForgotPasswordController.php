<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ForgotPasswordRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    /**
     * Display the form to request a password reset link.
     */
    public function showLinkRequestForm(): View
    {
        return view('admin.auth.forgot-password');
    }

    /**
     * Send a reset link to the given user.
     */
    public function sendResetLinkEmail(ForgotPasswordRequest $request): RedirectResponse
    {
        $email = $request->validated()['email'];
        $user = User::where('email', $email)->first();

        if ($user && $user->canAccessAdmin()) {
            Password::sendResetLink(['email' => $email]);
        }

        return back()->with('status', __('If an active administrator account exists for that email address, a password reset link has been sent.'));
    }
}
