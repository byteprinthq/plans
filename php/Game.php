<?php

declare(strict_types=1);

namespace Plans;

use Pterodactyl\Models\Egg;

/** What kind of game an egg is. The owner's word counts first (see Books), then what the egg itself says. */
final class Game
{
    public const array ALL = [
        'minecraft-java', 'minecraft-proxy', 'minecraft-bedrock', 'rust', 'ark-se', 'ark-sa', 'palworld', 'cs2', 'garrysmod', 'source', 'fivem',
        'valheim', 'terraria', '7dtd', 'zomboid', 'satisfactory', 'factorio', 'dayz', 'arma', 'enshrouded', 'vrising', 'unturned', 'conan', 'dst',
        'hytale', 'squad', 'scpsl', 'voice', 'bot', 'web', 'database', 'other',
    ];

    public static function of(Egg $egg): string
    {
        $said = Books::data(Books::GAMES)['games'][$egg->id] ?? null;

        return in_array($said, self::ALL, true) ? $said : self::detect($egg);
    }

    public static function detect(Egg $egg): string
    {
        return self::guess(
            (array) ($egg->inherit_features ?? $egg->features ?? []),
            $egg->tags->pluck('slug')->all(),
            (string) $egg->startup,
            implode(' ', array_values((array) $egg->docker_images)),
            (string) $egg->name,
        );
    }

    /**
     * Rules from the surest to the weakest: the program the egg starts, then its image, then its name; features and tags only say which family.
     *
     * @param  list<string>  $features
     * @param  list<string>  $tags
     */
    public static function guess(array $features, array $tags, string $startup, string $images, string $name): string
    {
        $start = strtolower($startup);
        $image = strtolower($images);
        $title = strtolower($name);
        $features = array_map(strtolower(...), array_filter($features, is_string(...)));
        $tags = array_map(strtolower(...), array_filter($tags, is_string(...)));
        $family = implode(' ', $tags);

        // Proxies and Bedrock start with Java or Wine too: their names say it first.
        if (preg_match('/\b(bungee ?cord|bungee|velocity|waterfall|travertine|flexpipe|geyser(mc)?|gate proxy|infrared)\b/', "$title $start")
            || preg_match('/\b(minecraft|mc)\b.*\bproxy\b|\bproxy\b.*\b(minecraft|mc)\b/', $title)) {
            return 'minecraft-proxy';
        }
        if (preg_match('/bedrock_server|pocketmine|nukkit|powernukkit|\bpmmp\b|endstone|levilamina|liteloader/', "$start $title $image")
            || (str_contains($title, 'bedrock') && ! str_contains($title, 'geyser'))) {
            return 'minecraft-bedrock';
        }

        // The program that is started. These names are those of the games' own servers.
        $programs = [
            'ark-sa' => '/arkascendedserver|asaserver|ark_ascended|shootergame\/binaries\/win64/',
            'ark-se' => '/shootergameserver/',
            'rust' => '/rustdedicated/',
            'palworld' => '/palserver|pal-linux|palworld/',
            'cs2' => '/game\/bin\/linuxsteamrt64\/cs2|\/cs2\b|\bcs2\.sh|-dedicated .*\+map de_.*\bcs2\b/',
            'garrysmod' => '/-game +garrysmod|gmod/',
            'fivem' => '/fxserver|run\.sh .*\+exec server\.cfg|citizenfx/',
            'valheim' => '/valheim_server/',
            'terraria' => '/terrariaserver|tshock|tmodloader/',
            '7dtd' => '/7daystodie|startserver\.sh.*serverconfig/',
            'zomboid' => '/projectzomboid|start-server\.sh.*-servername/',
            'satisfactory' => '/factoryserver|factorygame/',
            'factorio' => '/bin\/x64\/factorio|\/factorio\b/',
            'dayz' => '/dayzserver/',
            'arma' => '/arma3?server|armareforger|reforger/',
            'enshrouded' => '/enshrouded_server/',
            'vrising' => '/vrisingserver/',
            'unturned' => '/unturned_headless|serverhelper\.sh|unturned\.x86/',
            'conan' => '/conansandbox/',
            'dst' => '/dontstarve_dedicated_server/',
            'hytale' => '/hytaleserver/',
            'squad' => '/squadgameserver|squadgame/',
            'scpsl' => '/localadmin|scpsl/',
            'voice' => '/ts3server|tsserver|mumble-server|murmurd|murmur\.x86|teamspeak/',
            'database' => '/\b(mariadbd?|mysqld|postgres|redis-server|mongod|valkey-server|clickhouse)\b/',
        ];
        foreach ($programs as $game => $pattern) {
            if (preg_match($pattern, $start)) {
                return $game;
            }
        }

        // The images built for one game.
        $images = [
            'source' => '/games:source\b|steamcmd:source/',
            'rust' => '/games:rust\b/',
            'ark-se' => '/games:ark\b/',
            'ark-sa' => '/games:ark-?ascended|games:asa\b/',
            'fivem' => '/games:(fivem|redm)/',
            'valheim' => '/games:valheim/',
            'dayz' => '/games:dayz/',
            'arma' => '/games:arma3?/',
            'voice' => '/yolks:voice|teamspeak|mumble/',
            'database' => '/yolks:(mariadb|mysql|postgres|redis|mongodb)/',
        ];
        $fromImage = null;
        foreach ($images as $game => $pattern) {
            if (preg_match($pattern, $image)) {
                $fromImage = $game;
                break;
            }
        }

        // What the egg is called. A source engine game may still be Garry's Mod or CS2, so names come before the general image.
        $names = [
            'ark-sa' => '/\bark\b.*ascended|\basa\b|survival ascended/',
            'ark-se' => '/\bark\b/',
            'cs2' => '/counter.?strike ?2\b|\bcs ?2\b/',
            'garrysmod' => '/garry\'?s? ?mod|\bgmod\b/',
            'source' => '/counter.?strike|\bcs:?go\b|team fortress|\btf2\b|left ?4 ?dead|\bl4d2?\b|insurgency|source engine|\bsrcds\b|day of defeat|half.?life/',
            'fivem' => '/\bfivem\b|\bredm\b|cfx\.re/',
            'valheim' => '/valheim/',
            'terraria' => '/terraria|tshock|tmodloader/',
            '7dtd' => '/7 ?days? ?to ?die|\b7dtd\b|\b7d2d\b/',
            'zomboid' => '/zomboid/',
            'satisfactory' => '/satisfactory/',
            'factorio' => '/factorio/',
            'palworld' => '/palworld/',
            'dayz' => '/\bdayz\b/',
            'arma' => '/\barma\b|\barma ?[0-9]|reforger/',
            'enshrouded' => '/enshrouded/',
            'vrising' => '/v ?rising/',
            'unturned' => '/unturned/',
            'conan' => '/conan/',
            'dst' => '/don\'?t starve|\bdst\b/',
            'hytale' => '/hytale/',
            'squad' => '/^squad\b/',
            'scpsl' => '/\bscp\b|secret laboratory/',
            'voice' => '/teamspeak|mumble|\bts3\b|\bvoice\b/',
            'database' => '/mariadb|mysql|postgres|mongo ?db|\bredis\b|valkey|clickhouse|\bdatabase\b/',
            'bot' => '/\bbot\b|discord|lavalink|red ?bot|sinusbot|jmusic/',
            'web' => '/nginx|apache|caddy|\bweb ?server\b|website|wordpress|static site|\bphp\b/',
        ];
        // "Rust" alone is also a programming language: it is the game only with a sign of a game.
        if (preg_match('/^rust\b(?!.*(generic|lang|app|cargo))/', $title) && ! preg_match('/cargo|yolks:rust/', "$start $image")) {
            return 'rust';
        }
        foreach ($names as $game => $pattern) {
            if (preg_match($pattern, $title)) {
                return $game;
            }
        }
        if ($fromImage !== null) {
            return $fromImage;
        }

        // Minecraft in Java: the EULA question, a Minecraft tag, or the name of a server program.
        $named = preg_match('/minecraft|paper(mc)?\b|\bspigot|\bbukkit|\bpurpur|\bforge\b|neoforge|\bfabric\b|\bquilt\b|\bsponge|\bfolia\b|vanilla|mohist|arclight|\bmagma\b|curseforge|modrinth|modpack|feed the beast|\bftb\b|pufferfish|leaves\b/', "$title $family");
        $hinted = in_array('eula', $features, true)
            || preg_match('/java.*-jar +\{\{server_jarfile\}\}|forge|fabric-server/', $start);
        if ($named && ! preg_match('/\bbot\b/', $title) || $hinted && ! preg_match('/\b(generic|bot)\b/', $title)) {
            return 'minecraft-java';
        }

        // Family words from tags.
        $byTag = ['minecraft' => 'minecraft-java', 'voice' => 'voice', 'database' => 'database', 'bot' => 'bot', 'bots' => 'bot', 'web' => 'web', 'source-engine' => 'source', 'source' => 'source'];
        foreach ($byTag as $tag => $game) {
            if (in_array($tag, $tags, true) || in_array($tag, $features, true)) {
                return $game;
            }
        }
        if (preg_match('/srcds_(run|linux)|srcds\.exe/', $start)) {
            return 'source';
        }

        // A programming language by itself: somebody's own program, most often a bot.
        if (preg_match('/node ?js|nodejs|python|golang|\bjava\b|dotnet|\.net|\bbun\b|\bdeno\b|\bgeneric\b/', $title)
            || preg_match('/yolks:(nodejs|python|go|dotnet|bun|deno|java)_/', $image) && preg_match('/\b(node|python3?|go|dotnet|bun|deno)\b|\.(js|py)\b/', $start)) {
            return preg_match('/\b(source|srcds|steam)\b/', $title) ? 'other' : 'bot';
        }

        return 'other';
    }
}
