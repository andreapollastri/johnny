<?php

return [
    'path' => '/docs/users/',
    'title' => 'Users and roles',
    'nav' => 'Users and roles',
    'h1' => 'Users and roles',
    'description' => 'Admins and users in the Johnny panel: assign buckets to a user, who sees what, the keys they make, accounts from the API and from single sign-on.',
    'lead' => 'Two roles. An <strong>admin</strong> does everything. A <strong>user</strong> works in the buckets assigned to them — their files, their access keys — and sees nothing of the server: no transfers, no updates, no settings but their own.',
    'og' => ['title' => 'Admins, users, and the buckets they get', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<?= clips(['access'], ['caption' => 'Sign-in, second factors, single sign-on, admins and users, the audit log.']) ?>

<h2 id="roles">What each role can do</h2>
<?= table(['', 'Admin', 'User'], [
    ['Buckets', 'All of them; create, delete, size limits', 'The ones assigned; no create, delete or size limit'],
    ['Files', 'Everything in every bucket', 'Upload, browse, share, rename, delete, decrypt — in their buckets'],
    ['Access keys', 'All the keys; keys for all buckets', 'The keys they made, on their buckets only'],
    ['Dashboard', 'Disk, all buckets, transfers', 'Their buckets and their keys'],
    ['Transfers, syncs, connections', 'Yes', 'No'],
    ['Mirrors, backup checks', 'Yes', 'No'],
    ['Settings', 'Users, sign-on, notifications, email, domains, audit log, updates', 'Their account, second factor and API tokens'],
    ['API', 'Every endpoint, users included', 'No: the API is for admins'],
]) ?>
<p>Accounts that existed before 2.3 are admins. The first account of a new server is made on the server, and is an admin:</p>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan johnny:admin you@example.com 'a-strong-password'
TXT, 'bash') ?>

<h2 id="add">Add a user</h2>
<p><em>Settings → Users</em>, then <em>Add a user</em> (behind <em>confirm it is you</em>). Give the name, the email they sign in with and the role. For a user, tick the buckets they get — none at first is fine. Then either type a password, or let Johnny <strong>send them a link</strong> to choose their own (it needs <a href="/docs/email/">email</a>).</p>
<p>A user who is given a bucket sees it at once. Taking a bucket away also revokes, on that bucket, every key the user made: nothing they created keeps reaching it.</p>

<h2 id="admins">What admins cannot do to themselves</h2>
<ul>
  <li><strong>Delete their own account</strong> — another admin does it.</li>
  <li><strong>Change their own role</strong> — so a server is never left without an admin by mistake.</li>
</ul>
<p>Deleting an account can delete the keys it made too, or leave them to the admins. Every change — account, role, buckets added and removed, keys deleted — is in the <a href="/docs/audit-log/">audit log</a>.</p>

<h2 id="keys">The keys of a user</h2>
<p>A user creates keys on their buckets, with any <a href="/docs/access-keys/#scopes">scope</a>, and sees and deletes only those. Keys that reach all buckets, and the keys of other people, are for admins. On a <a href="/docs/mirrors/">mirror</a> keys only read, and mirrors are never given to users.</p>

<h2 id="api">The API</h2>
<p>The API is for admins. Users work in the panel: they cannot create <a href="/docs/account/#api-tokens">API tokens</a>, a token of theirs answers <code>403</code>, and an admin who is made a user loses their tokens. Admins create and change accounts, and assign buckets, through the API too: <code>/api/users</code> and <code>PUT /api/users/{id}/buckets</code> — see <a href="/docs/api/#users">the API</a>.</p>

<h2 id="sso">Accounts from single sign-on</h2>
<p>An account created at its first sign-in through a provider gets the provider’s default role, <em>user</em> unless you change it, and no bucket until an admin assigns one. The role can also come from a claim of the provider. See <a href="/docs/single-sign-on/#roles">Single sign-on</a>.</p>
<?php },
];
