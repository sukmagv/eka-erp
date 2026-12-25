<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Viewer accounts are read-only. Enforced server-side on every write
 * route (non-GET/HEAD/OPTIONS), regardless of what the UI shows.
 */
class EnsureCanWrite
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $isWrite = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            || $request->routeIs('*.create', '*.edit');
        if ($user && $user->role === 'viewer' && $isWrite) {
            abort(403, 'Viewer accounts are read-only.');
        }
        return $next($request);
    }
}
