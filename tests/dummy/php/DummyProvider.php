<?php

declare(strict_types=1);

namespace PlansDummy;

use Pterodactyl\Extensions\ExtensionProvider;

final class DummyProvider extends ExtensionProvider
{
    public function boot(): void
    {
        $this->loadExtensionTranslations();
        $this->registerApiRoutes();
    }
}
