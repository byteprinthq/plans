# Tests

One command for all of it but the speed: `bash tests/run.sh <panel>`. By hand, inside a test panel with Plans (copy `php/` and `tests/` to /tmp/plt):

    php /tmp/plt/tests/units.php                 games (78 eggs), decisions, stored values
    php /tmp/plt/tests/along.php                 what goes along with the panel's answer about a server = what each route says
    bash tests/dummy.sh <panel> install          a stand-in extension with a plans.json (remove: the same with `remove`)
    php /tmp/plt/tests/panel.php                 every route as each kind of person, wrong input, two at once, egg deleted, broken values
    bash tests/speed.sh <panel>                  200 eggs, 30 extensions, 2000 servers in a database of its own
