<?php

/**
 * The installation, step by step, as scripts/autoinstall.sh and the scripts it runs print it: the terminals of the
 * home page and of the Quickstart. When the installer changes what it asks or prints, change it here too.
 * Long stretches of package output are shortened to one progress bar.
 */

$head = static fn (string $t, int $d = 260): array => ['o' => [[$t, 'hl']], 'd' => $d];
$line = static fn (string $t, int $d = 60): array => ['o' => $t, 'd' => $d];
$repo = 'ubuntu@vps:/opt/johnny$';

return [
    [
        'title' => 'Step 1 — Point the DNS',
        'label' => 'Point the DNS',
        'text' => 'An <code>A</code> (or <code>AAAA</code>) record for the S3 hostname, and one for the panel, at the VPS — before you start: Let’s Encrypt checks them.',
        'script' => [
            ['c' => 'dig +short s3.example.com panel.s3.example.com', 'nocopy' => true],
            ['o' => '203.0.113.10', 'd' => 500],
            ['o' => '203.0.113.10'],
        ],
    ],
    [
        'title' => 'Step 2 — Clone the repository',
        'label' => 'Clone the repository',
        'text' => 'Into <code>/opt/johnny</code>, not under <code>/root</code>: the panel runs as <code>www-data</code>, and updates happen in this checkout.',
        'script' => [
            ['c' => 'sudo git clone https://github.com/andreapollastri/johnny /opt/johnny'],
            ['o' => "Cloning into '/opt/johnny'...", 'd' => 400],
            ['c' => 'cd /opt/johnny'],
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
            $line('Downloading Garage v2.4.1 (x86_64-unknown-linux-musl)...', 200),
            $line('Created /etc/johnny/garage.toml — edit if needed.', 300),
            $line('Service installed. Start with: systemctl start johnny-garage'),
            $line('Assigning layout: zone=dc1 capacity=1G node=a1b2c3d4e5f60718', 400),
            $line('Applying layout version 1 (first apply on a fresh cluster).', 200),
            ['o' => [['✓ ', 'ok'], ['bucket default · keys johnny-default and johnny-backup · /etc/johnny/credentials/', 'dim']], 'd' => 500],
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
            ['bar' => 'PHP 8.6-FPM, Composer, migrations, scheduler ', 'ms' => 2000],
            $line('Laravel panel installed at /opt/johnny/panel', 200),
            $line('Panel URL: https://panel.s3.example.com'),
            ['o' => ''],
            $head('=== Done ===', 400),
            $line('S3 endpoint: https://s3.example.com'),
            $line('Default app credentials: /etc/johnny/credentials/default-s3.env  (source before aws s3 ...)'),
            $line('Updates: the newest release every night at 02:30, server packages at 02:00'),
            $line('Web panel: https://panel.s3.example.com'),
        ],
    ],
    [
        'title' => 'Step 5 — Sign in, store a file',
        'label' => 'Sign in and store a file',
        'text' => 'Create the first panel account, then point any S3 client at the endpoint with the default key.',
        'script' => [
            ['c' => "sudo -u www-data php /opt/johnny/panel/artisan johnny:admin you@example.com 'a-strong-password'", 'p' => $repo],
            ['o' => [['User created.', 'ok']], 'd' => 500],
            ['c' => 'sudo cat /etc/johnny/credentials/default-s3.env', 'p' => $repo],
            ['o' => [['# johnny-default — use with AWS CLI / SDK (HTTPS endpoint set after domain step)', 'dim']], 'd' => 300],
            $line('export AWS_ACCESS_KEY_ID=GK8d2f0c1a9b3e4d5f6a7b8c9d'),
            $line('export AWS_SECRET_ACCESS_KEY=5e1f…'),
            $line('export AWS_DEFAULT_REGION=johnny'),
            $line('export AWS_ENDPOINT_URL=https://s3.example.com'),
            ['o' => ''],
            ['o' => [['# on your laptop, with those four variables exported:', 'dim']], 'd' => 400],
            ['c' => 'aws s3 cp ./cover.jpg s3://default/cover.jpg', 'p' => 'you@laptop:~$', 'nocopy' => true],
            ['o' => 'upload: ./cover.jpg to s3://default/cover.jpg', 'd' => 700],
        ],
    ],
];
