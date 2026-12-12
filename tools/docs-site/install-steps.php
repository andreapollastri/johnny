<?php

/**
 * The installation, step by step, as scripts/autoinstall.sh and the scripts it runs print it: the terminals of the
 * home page and of the Quickstart. When the installer changes what it asks or prints, change it here too.
 * Long stretches of package output are shortened to one progress bar; lines starting with # are notes for the
 * reader, not output. Each step ends on its payoff: the line that tells you it worked.
 */

$head = static fn (string $t, int $d = 260): array => ['o' => [[$t, 'hl']], 'd' => $d];
$line = static fn (string $t, int $d = 60): array => ['o' => $t, 'd' => $d];
$note = static fn (string $t, int $d = 400): array => ['o' => [[$t, 'dim']], 'd' => $d];
$ok = static fn (string $t, int $d = 500): array => ['o' => [['✓ ', 'ok'], [$t, '']], 'd' => $d];
$repo = 'ubuntu@vps:/opt/johnny$';
$laptop = 'you@laptop:~$';

return [
    [
        'title' => 'Step 1 — Point the DNS',
        'label' => 'Point the DNS',
        'text' => 'An <code>A</code> (or <code>AAAA</code>) record for the S3 hostname, and one for the panel, at the VPS — before you start: Let’s Encrypt checks them.',
        'script' => [
            ['c' => 'curl -4 -s ifconfig.me', 'nocopy' => true],
            ['o' => '203.0.113.10', 'd' => 500],
            $note('# the address of this VPS; now the two names you chose:'),
            ['c' => 'dig +short s3.example.com panel.s3.example.com', 'nocopy' => true],
            ['o' => '203.0.113.10', 'd' => 500],
            ['o' => '203.0.113.10'],
            $ok('Both names point here: Let’s Encrypt can issue their certificates.'),
        ],
    ],
    [
        'title' => 'Step 2 — Clone the repository',
        'label' => 'Clone the repository',
        'text' => 'Into <code>/opt/johnny</code>, not under <code>/root</code>: the panel runs as <code>www-data</code>, and updates happen in this checkout.',
        'script' => [
            ['c' => 'sudo git clone https://github.com/andreapollastri/johnny /opt/johnny'],
            ['o' => "Cloning into '/opt/johnny'...", 'd' => 400],
            ['c' => 'cd /opt/johnny && ls'],
            ['o' => 'CHANGELOG.md  LICENSE  README.md  VERSION  config  cron  demo  docs  panel  scripts  systemd  tools', 'd' => 300],
            $note('# scripts/ installs and runs the server, panel/ is the web panel and its API'),
            ['end' => $repo],
        ],
    ],
    [
        'title' => 'Step 3 — Run the autoinstaller',
        'label' => 'Run the autoinstaller',
        'text' => 'Packages, Garage, a single-node layout, the <code>default</code> bucket and two keys, written to <code>/etc/johnny/credentials/</code>.',
        'script' => [
            ['c' => 'sudo bash scripts/autoinstall.sh', 'p' => $repo],
            $head('=== Johnny autoinstall ===', 400),
            $line('This will install Garage, Caddy (HTTPS), rclone, and the johnny CLI.'),
            ['ask' => 'Continue? [y/N]', 'a' => 'y'],
            ['bar' => 'apt-get install python3 caddy rclone openssh-client jq … ', 'ms' => 1600],
            $line('Created /etc/johnny/garage.toml — edit if needed.', 300),
            $line('Service installed. Start with: systemctl start johnny-garage'),
            $line('Assigning layout: zone=dc1 capacity=1G node=a1b2c3d4e5f60718', 400),
            $line('Applying layout version 1 (first apply on a fresh cluster).', 200),
            $ok('Garage runs: bucket default, keys johnny-default (apps) and johnny-backup (nightly copies)'),
            $note('# next, the installer asks for the domains'),
            ['end' => $repo],
        ],
    ],
    [
        'title' => 'Step 4 — HTTPS and the panel',
        'label' => 'HTTPS and the panel',
        'text' => 'The S3 hostname gets a Caddy site with a Let’s Encrypt certificate; the panel, if you want it, its own hostname.',
        'script' => [
            $head('=== TLS / domain (Caddy + Let\'s Encrypt) ===', 200),
            ['ask' => 'Public domain for S3 API (DNS must already point here), e.g. storage.example.com:', 'a' => 's3.example.com'],
            ['o' => ''],
            $head('=== Laravel panel (optional) ===', 500),
            ['ask' => 'Install web panel hostname [panel.s3.example.com]:', 'a' => ''],
            ['ask' => 'Install Laravel panel now? [y/N]', 'a' => 'y'],
            ['bar' => 'PHP-FPM, Composer, migrations, scheduler ', 'ms' => 2000],
            $line('Panel URL: https://panel.s3.example.com', 200),
            $line("Create admin: sudo -u www-data php /opt/johnny/panel/artisan johnny:admin your@email.com 'password'"),
            ['o' => ''],
            $head('=== Done ===', 400),
            $line('S3 endpoint: https://s3.example.com'),
            $line('Default app credentials: /etc/johnny/credentials/default-s3.env  (source before aws s3 ...)'),
            $line('Updates: the newest release every night at 02:30, server packages at 02:00'),
            $line('Web panel: https://panel.s3.example.com'),
            ['end' => $repo],
        ],
    ],
    [
        'title' => 'Step 5 — Your first file, and a link to it',
        'label' => 'Store a file, share it',
        'text' => 'Create your panel account, then point any S3 client at the endpoint with the default key — and share a file with a link that expires.',
        'script' => [
            ['c' => "sudo -u www-data php panel/artisan johnny:admin you@example.com 'a-strong-password'", 'p' => $repo],
            ['o' => [['Admin created.', 'ok']], 'd' => 500],
            $note('# on your laptop: the four lines of /etc/johnny/credentials/default-s3.env'),
            ['c' => 'export AWS_ENDPOINT_URL=https://s3.example.com AWS_DEFAULT_REGION=johnny AWS_ACCESS_KEY_ID=GK8d2f… AWS_SECRET_ACCESS_KEY=5e1f…', 'p' => $laptop, 'nocopy' => true],
            ['c' => 'aws s3 cp ./invoice-0042.pdf s3://default/invoices/', 'p' => $laptop, 'nocopy' => true],
            ['o' => 'upload: ./invoice-0042.pdf to s3://default/invoices/invoice-0042.pdf', 'd' => 700],
            ['c' => 'aws s3 presign s3://default/invoices/invoice-0042.pdf --expires-in 86400', 'p' => $laptop, 'nocopy' => true],
            ['o' => [['https://s3.example.com/default/invoices/invoice-0042.pdf?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Expires=86400&…', 'dim']], 'd' => 500],
            $ok('Stored on your server, shared for a day. Sign in at https://panel.s3.example.com to see it.'),
            ['end' => $laptop],
        ],
    ],
];
