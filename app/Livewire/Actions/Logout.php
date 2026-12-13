<?php

namespace App\Livewire\Actions;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class Logout
{
    /**
     * Log the current user out of the application.
     */
    public function __invoke()
    {
        $portal = Session::get('auth_portal');

        Auth::guard('web')->logout();

        Session::invalidate();
        Session::regenerateToken();

        if (is_string($portal) && array_key_exists($portal, config('auth_portals.portals', []))) {
            return redirect()->route('auth.portal.login', ['portal' => $portal]);
        }

        return redirect('/');
    }
}
