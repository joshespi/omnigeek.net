<?php

namespace App\Livewire\Actions;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Component;

class Logout
{
    /**
     * Log the current user out of the application. The browser that $component runs in
     * is told to drop that user's unsaved text (js/unsaved-text.js).
     */
    public function __invoke(Component $component): void
    {
        $component->dispatch('logged-out', user: Auth::id());

        Auth::guard('web')->logout();

        Session::invalidate();
        Session::regenerateToken();
    }
}
