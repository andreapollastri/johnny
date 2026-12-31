<?php

return [
    'path' => '/docs/configuration/',
    'title' => 'Configuration reference',
    'nav' => 'Configuration',
    'h1' => 'Configuration',
    'description' => 'Every setting of the Johnny panel’s .env, and every file Johnny writes on the server: Garage, credentials, backups, updates, cron, sudoers and logs.',
    'lead' => 'The panel reads <code>panel/.env</code>; the rest of Johnny lives in a handful of files under <code>/etc/johnny</code>, <code>/etc/cron.d</code> and <code>/var</code>. Example configurations are in the <code>config/</code> folder of the repository.',
    'og' => ['title' => 'Configuration', 'kicker' => 'Docs · Deep dive'],
    'body' => function () { ?>

<h2 id="panel-env">The panel’s .env</h2>
<p>Besides Laravel’s own settings, <code>panel/.env</code> takes:</p>
<?= table(['Variable', 'Default', 'What it is for'], [
    ['<code>GARAGE_ACCESS_KEY_ID</code> · <code>GARAGE_SECRET_ACCESS_KEY</code>', 'from <code>default-s3.env</code>', 'The S3 key the panel uses: <code>johnny-default</code>'],
    ['<code>GARAGE_ENDPOINT</code> · <code>GARAGE_DEFAULT_REGION</code>', 'from <code>default-s3.env</code> · <code>johnny</code>', 'The public S3 URL and the region, also returned by the provisioning API'],
    ['<code>GARAGE_KEY_NAME</code>', '<code>johnny-default</code>', 'The key granted on every bucket created from the panel or the API'],
    ['<code>GARAGE_DATA_DIR</code>', '<code>/var/lib/johnny/data</code>', 'The filesystem of the dashboard’s disk gauge'],
    ['<code>GARAGE_INTERNAL_ENDPOINT</code>', '<em>empty</em>', 'The endpoint rclone uses for Johnny’s side of a transfer, e.g. <code>http://127.0.0.1:3900</code> to skip the reverse proxy; empty uses <code>GARAGE_ENDPOINT</code>'],
    ['<code>GARAGE_METRICS_TOKEN</code>', '<em>set by the 2.3 update</em>', 'The <code>metrics_token</code> of <code>/etc/johnny/garage.toml</code>: the panel counts delete and write calls for the <a href="/docs/notifications/#activity">alerts on unusual activity</a>'],
    ['<code>GARAGE_METRICS_URL</code>', '<code>http://127.0.0.1:3903/metrics</code>', 'Garage’s Prometheus metrics'],
    ['<code>JOHNNY_S3_ACCESS_LOG</code>', '<code>/var/log/caddy/johnny-s3-access.log</code>', 'Caddy’s JSON access log of the S3 site: the calls of the <a href="/docs/buckets/#usage">usage charts</a>. Created 0640, group <code>www-data</code>, by the 2.4 update'],
    ['<code>APP_TIMEZONE</code>', '<code>UTC</code>', 'The time zone of the schedules of <a href="/docs/mirrors/">mirrors</a> and <a href="/docs/backup-checks/">backup checks</a>'],
    ['<code>JOHNNY_CLI_BINARY</code>', '<code>/usr/local/bin/johnny</code>', 'The CLI used for buckets, keys and permissions'],
    ['<code>JOHNNY_CLI_SUDO_USER</code>', '<code>johnny</code>', 'Run the CLI as this user through <code>sudo -n</code>; empty to call it directly'],
    ['<code>JOHNNY_RCLONE_BINARY</code>', '<code>rclone</code>', 'The rclone that runs transfers and syncs'],
    ['<code>JOHNNY_PHP_BINARY</code>', '<em>detected</em>', 'The PHP CLI that runs a transfer in the background — set it when the web server’s PHP is not the one on the <code>PATH</code>'],
    ['<code>JOHNNY_TRANSFER_CONCURRENCY</code>', '<code>2</code>', 'Transfers running at the same time; the others wait their turn'],
    ['<code>JOHNNY_ZIP_KEEP_HOURS</code>', '<code>24</code>', 'How long a ZIP that is ready waits to be downloaded'],
    ['<code>JOHNNY_ZIP_MAX_ENTRIES</code> · <code>JOHNNY_ZIP_MAX_GB</code>', '<code>100000</code> · <code>50</code>', 'What a ZIP to extract may hold: files, and GB once uncompressed'],
    ['<code>JOHNNY_ZIP_DISK_RESERVE_GB</code>', '<code>2</code>', 'Disk space that preparing a ZIP always leaves free'],
    ['<code>JOHNNY_OPERATIONS_CONNECTION</code>', '<code>operations</code>', 'The queue connection of the <a href="/docs/buckets/#operations">operations in the background</a>. The workers of supervisor read this one: change both or neither'],
    ['<code>JOHNNY_UPDATE_STATE</code>', '<code>/var/lib/johnny-update/state.json</code>', 'The updater’s state, read by the Updates page'],
    ['<code>JOHNNY_UPDATE_SUDO</code>', '<code>true</code>', 'Run <code>johnny update …</code> through <code>sudo -n</code> as root; <code>false</code> calls it directly'],
    ['<code>JOHNNY_VERSION_FILE</code>', '<code>../VERSION</code>', 'The version shown as <em>Installed</em> on the Updates page'],
    ['<code>JOHNNY_REPOSITORY_URL</code>', 'the GitHub repository', 'Release and commit links, until the updater has recorded its repository'],
    ['<code>JOHNNY_DOMAINS_STATE</code>', '<code>/var/lib/johnny-domains/state.json</code>', 'The state of <code>johnny domains</code>, which <em>Settings → Domains</em> follows a change in'],
    ['<code>JOHNNY_DOMAINS_SUDO</code>', '<code>true</code>', 'Run <code>johnny domains …</code> through <code>sudo -n</code> as root; <code>false</code> calls it directly'],
    ['<code>APP_TIMEZONE</code>', '<code>UTC</code>', 'The timezone of the dates the panel shows'],
]) ?>
<p>After changing it, rebuild the cache: <code>sudo -u www-data php /opt/johnny/panel/artisan config:cache</code>. For email, see <a href="/docs/email/">Email</a>. <code>APP_URL</code> and <code>GARAGE_ENDPOINT</code> follow the domains: change those with <a href="/docs/domains/"><code>johnny domains</code></a> rather than here.</p>

<h2 id="files">Files on the server</h2>
<?= table(['File', 'What it holds'], [
    ['<code>/etc/johnny/garage.toml</code>', 'Garage’s configuration'],
    ['<code>/etc/johnny/backup.json</code>', 'Backup targets and retention (<code>600</code>)'],
    ['<code>/etc/johnny/credentials/default-s3.env</code>', 'The S3 credentials for apps and the panel: <code>johnny-default</code>'],
    ['<code>/etc/johnny/credentials/backup-internal-s3.env</code>', 'The credentials of the nightly backup: <code>johnny-backup</code>'],
    ['<code>/etc/johnny/repo.path</code>', 'Where the checkout is, for updates'],
    ['<code>/etc/johnny/update.env</code>', 'Updates: <code>UPDATE_CHANNEL</code>, <code>AUTO_UPDATE</code>, <code>SYSTEM_UPDATE</code>, <code>SYSTEM_REBOOT</code>, <code>JOHNNY_REPO</code> — see <a href="/docs/updates/#update-env">Updates</a>'],
    ['<code>/etc/johnny/migrations.state</code>', 'The last migration applied'],
    ['<code>/var/lib/johnny/</code>', 'Garage’s data and metadata'],
    ['<code>/var/lib/johnny-update/state.json</code>', 'The updater’s last check and last run, read by the panel'],
    ['<code>/var/backups/johnny/</code>', 'The panel’s database, backed up before each update (the newest 5)'],
    ['<code>/var/log/johnny-update.log</code>', 'The log of Johnny’s and the server’s updates'],
    ['<code>/var/lib/johnny-domains/state.json</code>', 'Where the S3 API and the panel answer and the last change of domain, read by the panel'],
    ['<code>/var/log/johnny-domains.log</code>', 'The log of the changes of domain'],
    ['<code>/var/log/johnny-nightly.log</code>', 'The log of the nightly backup'],
    ['<code>/etc/cron.d/johnny-nightly</code>', 'The server update at 02:00, Johnny’s at 02:30, the backup at 03:00'],
    ['<code>/etc/cron.d/johnny-panel</code>', 'The panel’s scheduler, every minute: syncs and keys for all buckets'],
    ['<code>/etc/supervisor/conf.d/johnny-worker.conf</code>', 'The two workers of the <a href="/docs/buckets/#operations">operations in the background</a>, written by every update; their log is <code>/var/log/johnny-worker.log</code>'],
    ['<code>/var/lib/johnny-public/</code>', 'The state and the ready-made pages of the <a href="/docs/public-buckets/">public buckets</a>'],
    ['<code>/etc/sudoers.d/johnny-panel</code>', 'What the panel may run: the CLI as <code>johnny</code>, the update and domain commands as root'],
    ['<code>/etc/caddy/johnny.caddy</code> · <code>johnny-panel.caddy</code>', 'The Caddy sites of the S3 hostname and of the panel, imported from <code>/etc/caddy/Caddyfile</code>; their address is the <a href="/docs/domains/">domain</a>'],
    ['<code>panel/.env</code>', 'The panel’s environment, above'],
]) ?>

<h2 id="examples">Examples in the repository</h2>
<?= table(['File', 'What it is'], [
    ['<code>config/caddy-johnny.caddy.example</code>', 'The Caddy site of the S3 hostname'],
    ['<code>config/caddy-panel.caddy.example</code>', 'The Caddy site of the panel'],
    ['<code>config/nginx-johnny-s3.conf.example</code>', 'The same for nginx, if you use it instead of Caddy'],
    ['<code>config/garage.toml.example</code>', 'Garage’s configuration'],
    ['<code>config/backup.json.example</code>', 'Backup targets'],
    ['<code>config/rclone.conf.example</code>', 'An rclone remote for Johnny'],
    ['<code>config/johnny-panel.sudoers.example</code>', 'The panel’s sudoers file'],
    ['<code>config/replication/*.env.example</code>', 'Garage-to-Garage replication — see <a href="/docs/backups/#more">Backups</a>'],
]) ?>
<?php },
];
