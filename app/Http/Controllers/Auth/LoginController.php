<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class LoginController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('home');
        }

        return view('auth.login', [
            'oauthConfigured' => filled(config('services.yandex.client_id'))
                && filled(config('services.yandex.client_secret'))
                && filled(config('services.yandex.redirect')),
        ]);
    }
}
