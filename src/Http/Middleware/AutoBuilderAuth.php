<?php

declare(strict_types=1);

namespace Grazulex\AutoBuilder\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class AutoBuilderAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        // Check if user is authenticated
        if (! $request->user()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            // Try to redirect to login route if it exists
            if (app('router')->has('login')) {
                return redirect()->guest(route('login'));
            }

            abort(401, 'Unauthenticated. Please log in first.');
        }

        // Check super admin access
        $superAdmins = config('autobuilder.authorization.super_admins', []);
        // Resolve the identifier through the Authenticatable contract so custom
        // primary keys (e.g. `user_id`, UUIDs) are respected.
        if (in_array($request->user()->getAuthIdentifier(), $superAdmins)) {
            return $next($request);
        }

        // Check gate authorization
        $gate = config('autobuilder.authorization.gate');
        if ($gate && ! $this->passesGate($request, (string) $gate)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthorized.'], 403);
            }

            abort(403, 'Unauthorized to access AutoBuilder.');
        }

        return $next($request);
    }

    /**
     * Whether the user passes the configured gate.
     *
     * A gate the application has not defined only lets users in on the local
     * environment: anywhere else, access must be granted explicitly by defining
     * the gate, listing super admins, or setting the gate to null.
     */
    protected function passesGate(Request $request, string $gate): bool
    {
        if (! Gate::has($gate)) {
            return app()->environment('local');
        }

        return Gate::forUser($request->user())->allows($gate);
    }
}
