<?php

// php tests/units.php: what needs no panel. Games from real egg names and startups of the common egg collections, decisions, broken values.
declare(strict_types=1);

require __DIR__.'/../php/Game.php';
require __DIR__.'/../php/Plans.php';
require __DIR__.'/../php/Catalog.php';
require __DIR__.'/../php/Looks.php';

use Plans\Catalog;
use Plans\Game;
use Plans\Looks;
use Plans\Plans;

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};

$java = 'java -Xms128M -XX:MaxRAMPercentage=95.0 -jar {{SERVER_JARFILE}}';
$y = 'ghcr.io/pterodactyl/yolks:';
$g = 'ghcr.io/parkervcp/games:';
$s = 'ghcr.io/parkervcp/steamcmd:debian';
$mc = ['eula', 'java_version', 'pid_limit'];
$steam = ['steam_disk_space'];
// name, startup, image, wanted, features, tags
$eggs = [
    ['Paper', $java, $y.'java_21', 'minecraft-java', $mc],
    ['Vanilla Minecraft', $java, $y.'java_21', 'minecraft-java', $mc],
    ['Forge Minecraft', 'java -Xms128M $( [[ ! -f unix_args.txt ]] && printf %s "-jar {{SERVER_JARFILE}}" || printf %s "@unix_args.txt" )', $y.'java_21', 'minecraft-java', $mc],
    ['Sponge (SpongeVanilla)', $java, $y.'java_21', 'minecraft-java', $mc],
    ['Purpur', $java, $y.'java_21', 'minecraft-java', $mc],
    ['Fabric', 'java -Xms128M -jar {{SERVER_JARFILE}}', $y.'java_21', 'minecraft-java', $mc],
    ['NeoForge', 'java -Xms128M @user_jvm_args.txt @libraries/net/neoforged/neoforge/unix_args.txt', $y.'java_21', 'minecraft-java', $mc],
    ['Quilt', $java, $y.'java_21', 'minecraft-java', []],
    ['Spigot', $java, $y.'java_17', 'minecraft-java', []],
    ['Folia', $java, $y.'java_21', 'minecraft-java', $mc],
    ['Mohist', $java, $y.'java_17', 'minecraft-java', $mc],
    ['CurseForge Generic', $java, $y.'java_17', 'minecraft-java', $mc],
    ['Modrinth Modpack', $java, $y.'java_21', 'minecraft-java', []],
    ['FTB Modpacks', './start.sh', $y.'java_17', 'minecraft-java', []],
    ['Bungeecord', $java, $y.'java_21', 'minecraft-proxy', $mc],
    ['Velocity', 'java -Xms128M -jar {{SERVER_JARFILE}}', $y.'java_21', 'minecraft-proxy', []],
    ['Waterfall', $java, $y.'java_21', 'minecraft-proxy', $mc],
    ['Travertine', $java, $y.'java_21', 'minecraft-proxy', []],
    ['GeyserMC', $java, $y.'java_21', 'minecraft-proxy', []],
    ['Vanilla Bedrock', 'LD_LIBRARY_PATH=. ./bedrock_server', $y.'debian', 'minecraft-bedrock', []],
    ['PocketmineMP', './bin/php7/bin/php ./PocketMine-MP.phar --no-wizard --disable-ansi', $y.'debian', 'minecraft-bedrock', []],
    ['Nukkit', 'java -Xms128M -jar {{SERVER_JARFILE}}', $y.'java_17', 'minecraft-bedrock', []],
    ['Rust', './RustDedicated -batchmode +server.port {{SERVER_PORT}} +server.identity "rust"', 'ghcr.io/pterodactyl/games:rust', 'rust', $steam],
    ['Rust Autowipe', './RustDedicated -batchmode', $g.'rust', 'rust', $steam],
    ['Ark: Survival Evolved', 'cd ShooterGame/Binaries/Linux && ./ShooterGameServer {{SERVER_MAP}}?listen', $g.'source', 'ark-se', $steam],
    ['Ark: Survival Ascended', 'ShooterGame/Binaries/Win64/ArkAscendedServer.exe TheIsland_WP?listen', $s, 'ark-sa', $steam],
    ['ARK: Survival Ascended (Proton)', 'proton run ./AsaApiLoader.exe', 'ghcr.io/parkervcp/steamcmd:proton', 'ark-sa', $steam],
    ['Palworld', './PalServer.sh -port={{SERVER_PORT}}', $s, 'palworld', $steam],
    ['Palworld (Proton)', 'proton run ./Pal/Binaries/Win64/PalServer-Win64-Test-Cmd.exe', 'ghcr.io/parkervcp/steamcmd:proton', 'palworld', $steam],
    ['Counter-Strike 2', './game/bin/linuxsteamrt64/cs2 -dedicated -port {{SERVER_PORT}} +map de_dust2', 'registry.gitlab.steamos.cloud/steamrt/sniper/platform:latest', 'cs2', ['gsl_token', 'steam_disk_space']],
    ['Counter-Strike: Global Offensive', './srcds_run -game csgo -console -port {{SERVER_PORT}}', '', 'source', ['gsl_token', 'steam_disk_space']],
    ['Garrys Mod', './srcds_run -game garrysmod -console -port {{SERVER_PORT}}', $g.'source', 'garrysmod', ['gsl_token', 'steam_disk_space']],
    ['Custom Source Engine Game', './srcds_run -game {{SRCDS_GAME}} -console', $g.'source', 'source', $steam],
    ['Team Fortress 2', './srcds_run -game tf -console', $g.'source', 'source', $steam],
    ['Insurgency', './srcds_run -game insurgency -console', $g.'source', 'source', $steam],
    ['Left 4 Dead 2', './srcds_run -game left4dead2 -console', $g.'source', 'source', $steam],
    ['FiveM', '$(pwd)/alpine/opt/cfx-server/ld-musl-x86_64.so.1 --library-path "$(pwd)/alpine/usr/lib/v8/" -- $(pwd)/alpine/opt/cfx-server/FXServer +set citizen_dir $(pwd)/alpine/opt/cfx-server/citizen/', $g.'fivem', 'fivem', []],
    ['RedM', '$(pwd)/alpine/opt/cfx-server/FXServer +set gamename rdr3', $g.'redm', 'fivem', []],
    ['Valheim', './valheim_server.x86_64 -name "{{SERVER_NAME}}" -port {{SERVER_PORT}}', $g.'valheim', 'valheim', $steam],
    ['Valheim (BepInEx)', './start_server_bepinex.sh', $s, 'valheim', $steam],
    ['Terraria Vanilla', './TerrariaServer.bin.x86_64 -config serverconfig.txt', $y.'mono_latest', 'terraria', []],
    ['tShock', './TShock.Server -config serverconfig.txt', $y.'dotnet_6', 'terraria', []],
    ['tModloader', './start-tModLoaderServer.sh -config serverconfig.txt', $y.'dotnet_8', 'terraria', []],
    ['7 Days To Die', './7DaysToDieServer.x86_64 -configfile=serverconfig.xml -dedicated', $s, '7dtd', $steam],
    ['Project Zomboid', './start-server.sh -port {{SERVER_PORT}} -servername "{{SERVER_NAME}}"', $s, 'zomboid', $steam],
    ['Satisfactory', './Engine/Binaries/Linux/*-Linux-Shipping FactoryGame -Port={{SERVER_PORT}}', $s, 'satisfactory', $steam],
    ['Factorio', './bin/x64/factorio --start-server {{SAVE_NAME}}.zip --port {{SERVER_PORT}}', $y.'debian', 'factorio', []],
    ['DayZ (Experimental)', './DayZServer -port={{SERVER_PORT}} -config=serverDZ.cfg', $g.'dayz', 'dayz', $steam],
    ['Arma 3', './arma3server_x64 -port={{SERVER_PORT}}', $g.'arma3', 'arma', $steam],
    ['Arma Reforger', './ArmaReforgerServer -config ./config.json', $s, 'arma', $steam],
    ['Enshrouded', 'wine ./enshrouded_server.exe', 'ghcr.io/parkervcp/yolks:wine_latest', 'enshrouded', $steam],
    ['V Rising', 'xvfb-run wine ./VRisingServer.exe -persistentDataPath ./save-data', 'ghcr.io/parkervcp/yolks:wine_latest', 'vrising', $steam],
    ['Unturned', './ServerHelper.sh +InternetServer/{{SERVER_NAME}}', $s, 'unturned', $steam],
    ['Conan Exiles', 'wine ./ConanSandboxServer.exe -log', 'ghcr.io/parkervcp/yolks:wine_latest', 'conan', $steam],
    ["Don't Starve Together", './dontstarve_dedicated_server_nullrenderer -cluster MyServer', $s, 'dst', $steam],
    ['Hytale', 'java -Xms128M -XX:AOTCache=Server/HytaleServer.aot -jar Server/HytaleServer.jar --assets Assets.zip', $y.'java_25', 'hytale', []],
    ['Squad', './SquadGameServer.sh Port={{SERVER_PORT}}', $s, 'squad', $steam],
    ['SCP: Secret Laboratory', './LocalAdmin {{SERVER_PORT}}', $y.'mono_latest', 'scpsl', []],
    ['Teamspeak3 Server', './ts3server default_voice_port={{SERVER_PORT}} license_accepted=1', $y.'debian', 'voice', []],
    ['Mumble Server', 'mumble-server -fg -ini murmur.ini', $y.'voice_mumble', 'voice', []],
    ['mariaDB', '{ /usr/sbin/mysqld & } && sleep 5 && mysql -u root', $y.'mariadb_10.3', 'database', []],
    ['Redis', '/usr/local/bin/redis-server /home/container/redis.conf', $y.'redis_6', 'database', []],
    ['PostgreSQL', 'postgres -D /home/container/postgres_db', $y.'postgres_14', 'database', []],
    ['MongoDB', 'mongod --fork --dbpath /home/container/mongodb/ --port ${SERVER_PORT}', $y.'mongodb_5', 'database', []],
    ['Nginx', './start.sh', 'ghcr.io/pterodactyl/yolks:nginx', 'web', []],
    ['Discord.js generic', 'if [[ -d .git ]]; then git pull; fi; /usr/local/bin/node /home/container/{{BOT_JS_FILE}}', $y.'nodejs_20', 'bot', []],
    ['discord.py generic', 'python3 /home/container/{{PY_FILE}}', $y.'python_3.12', 'bot', []],
    ['Red discordbot', 'redbot pterodactyl --token {{TOKEN}}', $y.'python_3.11', 'bot', []],
    ['Lavalink', 'java -jar Lavalink.jar', $y.'java_17', 'bot', []],
    ['node.js generic', 'node index.js', $y.'nodejs_22', 'bot', []],
    ['python generic', 'python app.py', $y.'python_3.12', 'bot', []],
    ['java generic', 'java -Xms128M -jar {{JARFILE}}', $y.'java_21', 'bot', []],
    ['rust generic', './target/release/app', $y.'rust_latest', 'bot', []],
    ['dotnet generic', 'dotnet {{DLL}}', $y.'dotnet_8', 'bot', []],
    ['Source', './run', '', 'other', []],
    ['Avorion', './server.sh', $s, 'other', $steam],
    ['Barotrauma', './DedicatedServer', $s, 'other', $steam],
    ['My own program', './run.sh', $y.'debian', 'other', []],
];
foreach ($eggs as [$name, $startup, $image, $wanted, $features]) {
    $is("game of $name", $wanted, Game::guess($features, [], $startup, $image, $name));
}
$is('an egg of one\'s own with the minecraft tag', 'minecraft-java', Game::guess([], ['minecraft'], './start.sh', '', 'Our world'));
$is('a voice tag', 'voice', Game::guess([], ['voice'], './run', '', 'Talk'));
$is('nothing at all', 'other', Game::guess([], [], '', '', ''));
foreach ($eggs as [$name, $startup, $image, $wanted, $features]) {
    $is("known kind for $name", true, in_array(Game::guess($features, [], $startup, $image, $name), Game::ALL, true));
}
$is('broken features', 'other', Game::guess([['x'], 5, null], [null], '', '', ''));
$is('very long startup', 'other', Game::guess([], [], str_repeat('a ', 200000), '', 'x'));

// Decisions
$book = [
    'plans' => [['id' => 'a', 'name' => 'Minecraft', 'mode' => 'auto', 'eggs' => [1, 2], 'limits' => ['names' => 3]], ['id' => 'b', 'name' => 'None', 'mode' => 'closed', 'eggs' => [3]], ['id' => 'c', 'name' => 'Forced', 'mode' => 'open', 'eggs' => [4]]],
    'rest' => ['mode' => 'auto', 'limits' => ['names' => 2]],
    'servers' => [7 => ['mode' => 'closed', 'limits' => []], 8 => ['mode' => 'open', 'limits' => ['names' => 9]]],
];
$mcj = ['minecraft-java'];
$d = fn (int $egg, int $server, string $game, array|string $games = ['minecraft-java'], ?array $b = null) => Plans::choose($b ?? $book, $games, $game, $egg, $server);
$is('plan, fits', true, $d(1, 1, 'minecraft-java')['open']);
$is('plan reason', ['plan', 'Minecraft'], [$d(1, 1, 'minecraft-java')['reason'], $d(1, 1, 'minecraft-java')['plan']]);
$is('plan auto does not fit', [false, 'unfit'], [$d(2, 1, 'rust')['open'], $d(2, 1, 'rust')['reason']]);
$is('closed plan', [false, 'plan'], [$d(3, 1, 'minecraft-java')['open'], $d(3, 1, 'minecraft-java')['reason']]);
$is('open plan where it does not fit', [true, 'plan'], [$d(4, 1, 'rust')['open'], $d(4, 1, 'rust')['reason']]);
$is('rest, fits', [true, 'rest'], [$d(99, 1, 'minecraft-java')['open'], $d(99, 1, 'minecraft-java')['reason']]);
$is('rest, unfit', [false, 'unfit'], [$d(99, 1, 'rust')['open'], $d(99, 1, 'rust')['reason']]);
$is('unknown game, not for all', [false, 'unknown'], [$d(99, 1, 'other')['open'], $d(99, 1, 'other')['reason']]);
$is('unknown game, for all', true, $d(99, 1, 'other', 'all')['open']);
$is('exception closed beats plan', [false, 'exception', null], [$d(1, 7, 'minecraft-java')['open'], $d(1, 7, 'minecraft-java')['reason'], $d(1, 7, 'minecraft-java')['plan']]);
$is('exception open beats closed plan', true, $d(3, 8, 'rust')['open']);
$is('exception limits', ['names' => 9], $d(1, 8, 'minecraft-java')['stored']);
$is('empty book', [true, 'rest'], [$d(1, 1, 'minecraft-java', 'all', [])['open'], $d(1, 1, 'minecraft-java', 'all', [])['reason']]);
foreach (['junk' => ['plans' => 'x', 'rest' => 'y', 'servers' => 'z'], 'junk plans' => ['plans' => [null, 5, 'a', ['eggs' => 'no']]], 'junk mode' => ['rest' => ['mode' => 'maybe', 'limits' => 'x']]] as $what => $junk) {
    $one = @$d(1, 1, 'minecraft-java', $mcj, $junk);
    $is("broken book: $what", [true, []], [$one['open'], $one['stored']]);
}

// Values
$number = ['type' => 'number', 'min' => 0, 'max' => 100, 'default' => 1];
$choice = ['type' => 'choices', 'of' => ['a', 'b'], 'default' => ['a', 'b']];
$switch = ['type' => 'switch', 'default' => true];
foreach ([[5, 5], [0, 0], [100, 100], [101, 100], [-1, 0], ['5', 1], [null, 1], [2.5, 1], [[], 1], [true, 1]] as [$in, $out]) {
    $is('number '.json_encode($in), $out, Catalog::value($number, $in));
}
foreach ([[['b'], ['b']], [[], []], [['b', 'a'], ['a', 'b']], [['c'], []], [['a', 5], ['a']], ['a', ['a', 'b']], [null, ['a', 'b']]] as [$in, $out]) {
    $is('choices '.json_encode($in), $out, Catalog::value($choice, $in));
}
foreach ([[false, false], [true, true], [0, true], ['false', true], [null, true]] as [$in, $out]) {
    $is('switch '.json_encode($in), $out, Catalog::value($switch, $in));
}

$is('stored limits as they count today', ['n' => 100, 'c' => ['b']], Catalog::fit(['n' => $number, 'c' => $choice, 's' => $switch], ['n' => 500, 'c' => ['b', 'gone'], 'old' => 3]));

// Whose exception counts: a part of a split server has those of the server it was made from
$of = ['servers' => [7 => ['mode' => 'closed'], 9 => ['mode' => 'open']]];
$is('a part of a closed server', false, Plans::choose($of, 'all', 'rust', 1, [8, 7])['open']);
$is('a part with its own exception', true, Plans::choose($of, 'all', 'rust', 1, [9, 7])['open']);
$is('a part of a server without one', 'rest', Plans::choose($of, 'all', 'rust', 1, [8, 6])['reason']);

// The table: an egg by itself beats its plan, a plan beats what is said for the game, the game beats "all other eggs"; an exception beats all
$table = ['plans' => [['id' => 'a', 'name' => 'A', 'eggs' => [1], 'mode' => 'closed', 'limits' => ['names' => 3]]], 'rest' => ['mode' => 'auto', 'limits' => ['names' => 1]],
    'servers' => [7 => ['mode' => 'closed', 'limits' => []]], 'modes' => ['eggs' => [1 => 'open', 2 => 'closed'], 'games' => ['rust' => 'closed', 'other' => 'open']]];
$of = fn (int $egg, int $server, string $game) => Plans::choose($table, 'all', $game, $egg, $server);
$is('an egg beats its plan and keeps the limits of it', [true, 'egg', ['names' => 3]], [$of(1, 1, 'rust')['open'], $of(1, 1, 'rust')['reason'], $of(1, 1, 'rust')['stored']]);
$is('an egg without a plan', [false, 'egg', ['names' => 1]], [$of(2, 1, 'valheim')['open'], $of(2, 1, 'valheim')['reason'], $of(2, 1, 'valheim')['stored']]);
$is('a new egg of a closed game', [false, 'game'], [$of(50, 1, 'rust')['open'], $of(50, 1, 'rust')['reason']]);
$is('a game nobody recognised, opened', true, Plans::choose($table, ['rust'], 'other', 50, 1)['open']);
$is('an exception beats the table', [false, 'exception'], [$of(1, 7, 'rust')['open'], $of(1, 7, 'rust')['reason']]);
foreach ([['modes' => 'x'], ['modes' => ['eggs' => 5]], ['modes' => ['eggs' => [1 => 'maybe']]], ['modes' => ['games' => ['rust' => ['a']]]]] as $junk) {
    $is('broken table: open', true, @Plans::choose($junk, 'all', 'rust', 1, 1)['open']);
}

// Appearance
$is('names of documents', [['', ''], ['g', 'rust'], ['e', '12'], ['s', '5'], null, null, null, null, null], array_map(Looks::about(...), ['@look', '@look:g:rust', '@look:e:12', '@look:s:5', '@look:g:chess', '@look:e:0', '@look:e:1x', "@look:e:1\n", '@games']));
$is('a broken document', [[], [], [], []], array_map(Looks::clean(...), ['x', null, ['items' => 5, 'order' => 'x'], ['items' => ['files' => ['shown' => 'no', 'icon' => '../x', 'place' => 'cellar', 'who' => 'me', 'names' => ['en' => '', 'xx' => 'A']], 'Bad Id' => ['shown' => false]], 'order' => [5, null]]]));
$is('markup is a name like another', true, Looks::name('<b onclick="x">Files</b>'));
foreach (['', ' a', "a\nb", "a\u{202E}b", str_repeat('x', 41), 5, null, "\xff"] as $bad) {
    $is('no name: '.json_encode($bad, JSON_PARTIAL_OUTPUT_ON_ERROR), false, Looks::name($bad));
}
$ext = fn (string $id, array|string $games, int $order): array => ['games' => $games, 'tab' => Looks::tab($id, null), 'menu' => ['icon' => 'x', 'order' => $order]];
$cat = ['config' => $ext('config', ['rust'], 40), 'files' => $ext('files', 'all', 41), 'players' => $ext('players', ['rust'], 42), 'rusttools' => $ext('rusttools', ['rust'], 46), 'seasons' => ['games' => 'all', 'tab' => 'more', 'menu' => null], 'trash' => $ext('trash', 'all', 50)];
$ids = fn (array $menu): string => implode(' ', array_map(fn (array $one): string => $one['id'].':'.$one['place'], $menu['items'])).' | '.implode(' ', $menu['hidden']);
$menu = fn (array $levels, string $game = 'rust', string $who = 'all', string $language = 'de') => Looks::resolve($cat, $levels, $game, $who, $language);
$is('the usual menu', 'rusttools:tab config:tab players:tab files:entry trash:entry | ', $ids($menu([])));
$is('without a game no tabs', 'config:entry files:entry players:entry rusttools:entry trash:entry | ', $ids($menu([], 'other')));
$is('hidden', 'rusttools:tab config:tab players:tab files:entry | trash', $ids($menu([['items' => ['trash' => ['shown' => false]]]])));
$is('the nearest wins', 'rusttools:tab config:tab players:tab files:entry trash:entry | ', $ids($menu([['items' => ['trash' => ['shown' => true]]], ['items' => ['trash' => ['shown' => false]]]])));
foreach (['all' => 'config files', 'owner' => 'config', 'admin' => ''] as $viewer => $gone) {
    $is("who sees: $viewer", $gone, implode(' ', $menu([['items' => ['files' => ['who' => 'owner'], 'config' => ['who' => 'admin']]]], 'rust', $viewer)['hidden']));
}
$is('field by field', ['id' => 'files', 'place' => 'search', 'name' => 'Dateien', 'icon' => 'folder'], $menu([['items' => ['files' => ['icon' => 'folder']]], ['items' => ['files' => ['names' => ['de' => 'Dateien'], 'icon' => 'x', 'place' => 'search']]]])['items'][4]);
$is('another language keeps its name', false, isset($menu([['items' => ['files' => ['names' => ['de' => 'Dateien']]]]], 'rust', 'all', 'en')['items'][3]['name']));
$is('an own order, new ones behind', ['players:tab rusttools:tab config:tab trash:entry files:entry | ', true], [$ids($menu([['order' => ['trash', 'gone', 'players']]])), $menu([['order' => ['trash', 'gone', 'players']]])['sorted']]);

echo "$asked asked, $wrong wrong, ".count($eggs)." eggs\n";
exit($wrong ? 1 : 0);
