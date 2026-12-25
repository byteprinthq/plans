# Tests

One command for all of it but the speed: `bash tests/run.sh <panel>`. By hand, inside a test panel with Plans (copy `php/` and `tests/` to /tmp/plt):

    php /tmp/plt/tests/units.php                 games (78 eggs), decisions, stored values
    bash tests/same.sh <panel>                   the page's preview and table say what the panel says: 3000 cases by chance
    php /tmp/plt/tests/along.php                 what goes along with the panel's answer about a server = what each route says
    bash tests/dummy.sh <panel> install          a stand-in extension with a plans.json (remove: the same with `remove`)
    php /tmp/plt/tests/panel.php                 every route as each kind of person, wrong input, two at once, egg deleted, broken values
    bash tests/speed.sh                          300 eggs, 45 extensions, 5000 servers in a database of its own: how fast, and tests/attack.php, what somebody
                                                 does who wants to break it (closed addresses, old files, broken rows, two at once, things deleted)
