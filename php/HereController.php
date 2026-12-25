<?php

declare(strict_types=1);

namespace Plans;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Server;

final class HereController
{
    public function __invoke(Request $request, Server $server): JsonResponse
    {
        return new JsonResponse(Plans::here($server, $request->user()));
    }
}
