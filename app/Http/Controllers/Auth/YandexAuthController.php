<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

final class YandexAuthController extends Controller
{
    public function redirect(Request $request): SymfonyRedirectResponse|RedirectResponse
    {
        if (! $this->isConfigured()) {
            return redirect()->route('login')->withErrors([
                'oauth' => 'Вход через Яндекс ещё не настроен. Заполните YANDEX_CLIENT_ID, YANDEX_CLIENT_SECRET и YANDEX_REDIRECT_URI.',
            ]);
        }

        return Socialite::driver('yandex')
            ->scopes(['login:info', 'login:email'])
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! $this->isConfigured()) {
            return redirect()->route('login')->withErrors([
                'oauth' => 'Вход через Яндекс ещё не настроен.',
            ]);
        }

        try {
            $yandexUser = Socialite::driver('yandex')->user();
        } catch (Throwable $exception) {
            Log::warning('Yandex OAuth callback failed', [
                'exception' => $exception::class,
            ]);

            return redirect()->route('login')->withErrors([
                'oauth' => 'Не удалось войти через Яндекс. Попробуйте ещё раз.',
            ]);
        }

        $yandexId = trim((string) $yandexUser->getId());

        if ($yandexId === '') {
            Log::warning('Yandex OAuth callback returned an empty user id.');

            return redirect()->route('login')->withErrors([
                'oauth' => 'Яндекс не вернул идентификатор пользователя. Попробуйте ещё раз.',
            ]);
        }
        $email = $yandexUser->getEmail();
        $user = User::query()->where('yandex_id', $yandexId)->first();

        if ($user === null) {
            $user = new User(['yandex_id' => $yandexId]);
        }

        if ($email !== null && $email !== '') {
            $emailTaken = User::query()
                ->where('email', $email)
                ->whereKeyNot($user->id ?? 0)
                ->exists();

            if (! $emailTaken) {
                $user->email = $email;
            }
        }

        $name = strip_tags((string) ($yandexUser->getName() ?: $yandexUser->getNickname() ?: 'Игрок'));
        $name = trim(preg_replace('/[<>\r\n]+/u', ' ', $name) ?? '');
        $user->name = mb_substr($name !== '' ? $name : 'Игрок', 0, 60);
        $user->avatar_url = $yandexUser->getAvatar();
        $user->last_login_at = now();

        if (in_array($yandexId, array_map('strval', (array) config('chess.admin_yandex_ids', [])), true)) {
            $user->is_admin = true;
        }

        $user->save();

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('home'))->with('status', 'Вы вошли как '.$user->name.'.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Вы вышли из аккаунта.');
    }

    private function isConfigured(): bool
    {
        return filled(config('services.yandex.client_id'))
            && filled(config('services.yandex.client_secret'))
            && filled(config('services.yandex.redirect'));
    }
}
