<?php

declare(strict_types=1);

namespace Plans;

use Illuminate\Http\JsonResponse;
use Pterodactyl\Models\Server;

final class HereController
{
    public function __invoke(Server $server): JsonResponse
    {
        return new JsonResponse(['closed' => Plans::closed($server)]);
    }
}
