<?php

return [
    'path' => '/docs/local-demo/',
    'title' => 'Local demo and development',
    'nav' => 'Local demo',
    'h1' => 'Johnny on your laptop',
    'description' => 'Run Johnny locally with a real Garage node and sample data, develop the panel, run the tests, and take the screenshots of the documentation again.',
    'lead' => 'The whole stack on your laptop — to try Johnny, to work on the panel, or to take the screenshots of these pages again. Nothing is installed system-wide: all state lives in <code>demo/.state/</code>.',
    'og' => ['title' => 'Johnny on your laptop', 'kicker' => 'Docs · Deep dive'],
    'body' => function () { ?>

<h2 id="demo">The demo</h2>
<?= code(<<<'TXT'
brew install garage        # or put a Garage 2.x binary in PATH, or set GARAGE_BIN
bash demo/up.sh            # Garage + about 1 GB of sample data + the panel on http://127.0.0.1:8099
bash demo/down.sh --wipe   # stop it and delete the demo data
TXT, 'bash') ?>
<p>Sign in with <code>demo@johnny.test</code> / <code>johnny-demo</code>. The seed creates eight buckets, seven application keys with different scopes, three API tokens, and provisions <code>tenant-acme</code> through the real API; then a user and a second admin, a mirror of <code>db-backups</code>, a public bucket, three backup checks and 30 days of usage. The panel’s scheduler runs too, as cron does on a server. Details are in <code>demo/README.md</code>.</p>

<h2 id="attack">The night a key is stolen</h2>
<p>Server A backs up to <code>db-backups</code> with the <code>backup-agent</code> key. Play the night someone breaks into it:</p>
<?= code(<<<'TXT'
php demo/attack.php
# attacker: 8 objects deleted from db-backups with the backup-agent key
# alert: Many files deleted from db-backups
# mirror: 0 files copied, 0 updated, 8 deleted (their old versions are in the history). The history is frozen …
# check Nightly Postgres dumps: failed — The folder postgres/ is missing or empty.
TXT, 'bash') ?>
<p>Every line after the first comes from the panel’s own code. Then open the bell, the <em>Mirror</em> tab of <code>db-backups</code>, and <code>db-backups-mirror</code> → <code>history/</code>: last night’s dumps are all there. See <a href="/docs/mirrors/">Mirrored buckets</a>.</p>

<h2 id="screenshots">The screenshots</h2>
<p>The pictures of the panel on this site and in the README come from the demo:</p>
<?= code(<<<'TXT'
npm --prefix demo install
node demo/screenshots.mjs          # docs/img/*.jpg
cd tools/docs-site && node media.mjs && php build.php
TXT, 'bash') ?>
<p>The screenshots of the Transfers pages use sample connections and syncs that <code>demo/showcase.php</code> writes and removes, since a laptop has no other provider; the last ones are taken after <code>demo/attack.php</code>. When a screen’s layout moves, check the clips that use it in <code>tools/docs-site/clips.php</code>: <code>python3 tools/videos/clipsheet.py</code> draws every shot as the player frames it. The two videos are made by the scripts of <code>tools/videos</code>.</p>

<h2 id="development">Developing the panel</h2>
<?= code(<<<'TXT'
cd panel
composer install
composer test              # PHPUnit: CLI parsers (real Garage 2.4 output), web UI, API, security guards
vendor/bin/pint            # code style
php artisan schedule:work  # scheduled syncs and keys for all buckets, without cron
cd .. && python3 -m unittest discover -s scripts/tests
TXT, 'bash') ?>
<p>GitHub Actions runs the panel’s tests, Pint, <code>composer audit</code>, the Python tests and ShellCheck on every push and pull request.</p>

<h2 id="docs-site">This site</h2>
<p>johnny.web.ap.it is built from <code>tools/docs-site</code> into <code>docs/</code>, which Netlify publishes as it is: change a page in <code>tools/docs-site/pages/</code>, run <code>php tools/docs-site/build.php</code>, and commit both. Every page has an <em>Edit this page</em> link.</p>
<?php },
];
