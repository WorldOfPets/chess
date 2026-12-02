<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Promotes a logged-in user when their Yandex ID appears in .env.
 *
 * This makes CHESS_ADMIN_YANDEX_IDS work immediately after editing .env,
 * without requiring a logout/login cycle.
 */
final class SyncConfiguredAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $configuredIds = array_map('strval', (array) config('chess.admin_yandex_ids', []));

        if (
            $user !== null
            && ! $user->is_admin
            && $user->yandex_id !== null
            && in_array((string) $user->yandex_id, $configuredIds, true)
        ) {
            $user->is_admin = true;
            $user->save();
        }

        return $next($request);
    }
}
