<?php

declare(strict_types=1);

namespace Plans;

use Closure;
use Illuminate\Http\Request;
use Pterodactyl\Models\Server;
use Symfony\Component\HttpFoundation\Response;

/** Added to every page route of another extension on a server, behind the panel's own checks. */
final class Guard
{
    public function handle(Request $request, Closure $next, string $extension): Response
    {
        $server = $request->route('server');
        abort_if($server instanceof Server && ! Plans::open($extension, $server), 403, trans('ext-plans::ui.refused'));

        return $next($request);
    }
}
