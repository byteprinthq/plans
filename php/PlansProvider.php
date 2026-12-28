<?php

declare(strict_types=1);

namespace Plans;

use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Events\Extensions\ExtensionRemoving;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

final class PlansProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // The menu of every server asks this: it goes along with the panel's own answer.
        Along::with($this->id(), fn (User $user, Server $server): array => Plans::here($server, $user));
        $this->registerFields(Egg::class, EggFields::class);

        // Closed means closed: the routes of the other extensions on a server answer 403, whoever asks.
        Event::listen(function (RouteMatched $event): void {
            if (preg_match('#^api/client/servers/\{server\}/extensions/([a-z][a-z0-9-]*)(/|$)#', $event->route->uri(), $found) && $found[1] !== 'plans') {
                $guard = Guard::class.':'.$found[1];
                if (! in_array($guard, $event->route->middleware(), true)) {
                    $event->route->middleware($guard);
                }
            }
        });

        Egg::saved(static fn () => Books::changed());
        Egg::deleted(static fn (Egg $egg) => Books::gone("@look:e:$egg->id"));
        Server::deleted(static fn (Server $server) => Books::gone("@look:s:$server->id", false));
        // When the panel says that it is removed, the files are gone already: what clears up is read before.
        Event::listen(static function (ExtensionRemoving $removing): void {
            if ($removing->manifest->id === 'plans') {
                array_map(class_exists(...), [Books::class]);
            }
        });
        Event::listen(static function (ExtensionRemoved $removed): void {
            if ($removed->identifier === 'plans') {
                Schema::dropIfExists('plansx_books');
                DB::table('migrations')->where('migration', '2026_12_23_000000_create_plansx_tables')->delete();
            }
            Books::changed();
        });
    }
}
