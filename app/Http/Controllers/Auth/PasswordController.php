<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
            'doit_changer_mot_de_passe' => false,
            'remember_token' => \Illuminate\Support\Str::random(60),
        ])->save();

        // 🔒 Les autres appareils connectés à ce compte sont déconnectés (session volée inutilisable)
        \App\Support\Sessions::fermerLesAutres($request->user()->id, $request->session()->getId());

        return back()->with('status', 'password-updated');
    }
}
