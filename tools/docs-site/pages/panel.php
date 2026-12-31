<?php

return [
    'path' => '/docs/panel/',
    'title' => 'The web panel',
    'nav' => 'A tour of the panel',
    'h1' => 'A panel you will actually open',
    'description' => 'A tour of the Johnny panel: the bar, the dashboard, Jump to…, light and dark, who can sign in, and how to install the panel on a server that skipped it.',
    'lead' => 'The panel is a quiet, keyboard-friendly interface to everything on the node: buckets and their files, access keys, transfers to and from other providers, updates. One bar on top, light and dark, no build step.',
    'og' => ['title' => 'A panel you will actually open', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<?= clips(['operate'], ['caption' => 'Nightly updates, limits, expiry rules in plain words, confirmations, Jump to… and the dark theme.']) ?>

<h2 id="bar">The bar</h2>
<p>Everything starts from one bar on top: <strong>Dashboard</strong>, <strong>Buckets</strong>, <strong>Access keys</strong>, <strong>Transfers</strong> and <strong>Operations</strong> (each with the number of those under way) and <strong>Settings</strong>, then <em>Jump to…</em>, the bell, an arrow when a new version is waiting, the theme, and the account menu with <em>Settings</em>, <em>API docs</em> and <em>Log out</em>.</p>

<h2 id="dashboard">The dashboard</h2>
<?= shot('dashboard', 'The dashboard: 1.06 GB stored, disk 43.6% used with 259.69 GB free, 8 buckets, 263 objects, 7 access keys; the largest buckets and the ones with most objects; recent transfers with their state') ?>
<p>What the node stores and how much room is left: stored data against the disk Garage writes to (<code>GARAGE_DATA_DIR</code>), the number of buckets, objects and keys, the largest buckets and those with most objects, and the latest transfers. Counting means listing every object, so the figures are cached for a minute; <em>Refresh</em> counts again.</p>

<h2 id="jump-to">Jump to…</h2>
<?= shot('palette', 'Jump to… open over the dashboard, with “me” typed: media-library, customer-exports and tenant-acme listed as buckets') ?>
<p><kbd>⌘</kbd> <kbd>K</kbd>, <kbd>Ctrl</kbd> <kbd>K</kbd> or <kbd>/</kbd> opens it anywhere: type part of the name of a page or a bucket, move with the arrows, <kbd>Enter</kbd> to open.</p>

<h2 id="pages">The pages</h2>
<?= cards([
    ['/docs/buckets/', 'Buckets', 'Create and delete buckets; inside one, its files, its access keys, its settings and the lines to connect to it.', 'folder'],
    ['/docs/access-keys/', 'Access keys', 'Keys for chosen buckets or for all of them, each with one scope.', 'key'],
    ['/docs/transfers/', 'Transfers', 'Connections, imports, exports and scheduled syncs.', 'swap'],
    ['/docs/buckets/#operations', 'Operations', 'What runs in the background on the files: emptying, deleting folders and mirrors, ZIPs. Progress, stop, how each one ended.', 'refresh'],
    ['/docs/updates/', 'Updates', 'The installed build, the channel, the nightly switches and the server’s packages.', 'refresh'],
    ['/docs/account/', 'Settings', 'Your account, sign-in and API tokens; for admins, users, sign-on, notifications, backup checks, buckets, email, domains and updates.', 'lock'],
    ['/docs/api/', 'API docs', 'Swagger UI at <code>/api/docs</code>, linked from Settings.', 'code'],
]) ?>

<h2 id="settings">Settings</h2>
<p>Settings has its sections on the left, grouped: <em>Your account</em> (profile and password, sign-in and security, API tokens), and for admins <em>People and sign-in</em> (users, single sign-on, audit log), <em>Alerts and backups</em> (notifications, backup checks) and <em>Server</em> (buckets, email, domains, updates). Long pages have tabs of their own.</p>
<p>What cannot be undone sits in a <em>Danger zone</em> at the bottom of its page, and always asks first, in the panel’s own dialog — never the browser’s. Deleting a bucket, turning a mirror off or making a bucket private asks to type its name.</p>
<p>The version at the bottom of every page links to this site.</p>

<h2 id="theme">Light and dark</h2>
<?= shots(
    shot('objects-dark', 'The file browser in the dark theme'),
    shot('transfers-dark', 'The Transfers page in the dark theme')
) ?>
<p>The panel follows the appearance of the system; the toggle in the bar overrides it, on that browser.</p>

<h2 id="who">Who can sign in</h2>
<p>Two roles. An <strong>admin</strong> does everything, including starting an update and managing the other accounts. A <strong>user</strong> works in the buckets assigned to them — their files, their access keys — and sees nothing else. Admins add accounts in <a href="/docs/users/"><em>Settings → Users</em></a>; the first one is created on the server with <code>artisan johnny:admin</code>. There is no sign-up page. Turn on <a href="/docs/account/#two-factor">two-factor authentication</a> for each.</p>
<?= callout('<p>To give someone access to <em>data</em> without access to the panel, give them an <a href="/docs/access-keys/">access key</a> with the scope they need, on the buckets they need.</p>', 'tip') ?>

<h2 id="install-later">Install the panel later</h2>
<p>If you skipped the panel during the autoinstall, add it at any time:</p>
<?= code(<<<'TXT'
sudo bash scripts/install-panel.sh /opt/johnny https://panel.example.com
TXT, 'bash') ?>
<p>The script installs the newest PHP-FPM the panel supports (8.6 today, from <code>packages.sury.org</code>) and Composer, runs the migrations and caches, writes the Garage credentials of <code>default-s3.env</code> into <code>panel/.env</code>, installs the scheduler (<code>/etc/cron.d/johnny-panel</code>), supervisor with the workers of the <a href="/docs/buckets/#operations">operations in the background</a>, and the sudoers file the panel needs. Then add a Caddy site for it — <code>config/caddy-panel.caddy.example</code>, with the socket the script names at the end:</p>
<?= code(<<<'TXT'
panel.example.com {
    root * /opt/johnny/panel/public
    encode gzip zstd
    php_fastcgi unix//run/php/php8.6-fpm.sock
    file_server
}
TXT, 'caddy', '/etc/caddy/johnny-panel.caddy') ?>
<p>Import it from <code>/etc/caddy/Caddyfile</code>, reload Caddy, and <a href="/docs/quickstart/#first-account">create the first account</a>.</p>
<?php },
];
