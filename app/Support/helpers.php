<?php

use App\Models\User;

if (! function_exists('dashboard_route_for')) {
    function dashboard_route_for(User $user): string
    {
        if ($user->isCompany()) {
            return route('company.dashboard');
        }

        if ($user->isAgent()) {
            return route('agent.dashboard');
        }

        return route('profile.edit');
    }
}
