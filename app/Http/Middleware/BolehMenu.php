<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class BolehMenu
{
    public function handle(Request $request, Closure $next, string ...$menus)
    {
        $u = $request->user();
        if (! $u->is_active) {
            auth()->logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'Akun ini sudah dinonaktifkan. Hubungi admin.']);
        }
        if ($u->must_change_password && ! $request->routeIs('sandi.*', 'keluar')) {
            return redirect()->route('sandi.baru');
        }
        abort_unless(! $menus || collect($menus)->contains(fn ($m) => $u->allowed($m)), 403);

        return $next($request);
    }
}
