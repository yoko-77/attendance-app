<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\LogoutResponse;

class RoleLogoutResponse implements LogoutResponse
{
    public function toResponse($request): RedirectResponse
    {
        $loginPage = $request->is('admin/logout')
            ? '/admin/login'
            : '/login';

        return redirect($loginPage);
    }
}
