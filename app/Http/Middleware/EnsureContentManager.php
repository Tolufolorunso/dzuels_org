<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureContentManager
{
    /**
     * Restrict route access to administrators and content editors.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->user()->canManageContent()) {
            abort(403, 'Unauthorized action. Content management privileges required.');
        }

        return $next($request);
    }
}
