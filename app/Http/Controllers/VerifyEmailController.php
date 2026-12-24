<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerifyEmailController extends Controller
{
    /**
     * No login is needed: the letter is often opened on another device, and the signature proves access to the mailbox.
     */
    public function __invoke(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = $request->hasValidRelativeSignature() ? User::find($id) : null;
        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect('/account?email=invalid');
        }
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return redirect('/account?email=verified');
    }
}
