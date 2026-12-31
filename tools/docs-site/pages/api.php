<?php

$ep = static fn (string $method, string $path, string $what): array => [
    implode(' ', array_map(static fn (string $m): string => '<span class="badge">'.$m.'</span>', explode(' ', $method))),
    '<code>'.e($path).'</code>',
    $what,
];

return [
    'path' => '/docs/api/',
    'title' => 'The Johnny API',
    'nav' => 'The API',
    'h1' => 'The API',
    'description' => 'The JSON API of the Johnny panel: Sanctum tokens, an OpenAPI 3 spec and Swagger UI, one-call bucket provisioning, and 58 endpoints for buckets and their settings, mirrors, users, keys and scopes, connections, transfers and syncs — for the tokens of admins.',
    'lead' => '58 JSON endpoints for the admins of Johnny: buckets and their size limits, mirrors, users and their buckets, keys and scopes, connections, transfers and syncs — and one call that creates a bucket with a key of its own. Objects themselves are read and written with the S3 API, using an access key.',
    'og' => ['title' => 'A bucket and its key, {in one call}', 'kicker' => 'Docs · Use it'],
    'body' => function () use ($ep) { ?>

<h2 id="auth">Authentication</h2>
<p>Every endpoint except the documentation takes a Laravel Sanctum personal access token — created in <a href="/docs/account/#api-tokens"><em>Settings → Panel API tokens</em></a> or with <code>artisan johnny:api-token</code>. Send it with every request:</p>
<?= code(<<<'TXT'
Authorization: Bearer <your-token>
Accept: application/json
TXT, 'http') ?>
<p>The base URL is the panel’s: <code>https://panel.example.com/api</code>.</p>
<p><strong>The API is for admins.</strong> A token acts as its account, and only the tokens of admins are accepted: <a href="/docs/users/">users</a> work in the panel, cannot create tokens, and any token of theirs answers <code>403</code>. An admin who is made a user loses their tokens.</p>

<h2 id="openapi">The spec and Swagger UI</h2>
<p>The full contract, with every field and response, is an OpenAPI 3 spec served by the panel at <code>/api/openapi.yaml</code>. <code>/api/docs</code> renders it with Swagger UI, in the browser, without a token. Generate a client from it, or import it into Postman or Insomnia.</p>

<h2 id="conventions">Conventions</h2>
<ul>
  <li>Reads answer <code>{"data": …}</code>; errors answer <code>{"message": "…", "detail": "…"}</code>.</li>
  <li><code>422</code> is a validation error, <code>409</code> a resource that is busy or in use — a transfer running, a connection used by a sync — <code>404</code> an unknown bucket, key or id, <code>403</code> a system key.</li>
  <li>Sizes are bytes, intervals minutes, dates ISO 8601.</li>
  <li>Garage cannot rename buckets or keys: there are no routes for that.</li>
</ul>

<h2 id="provisioning">Provision a bucket and its key</h2>
<p><code>POST /api/buckets/provision</code> creates a bucket, creates a key, gives the key its scope on the bucket, and gives the panel’s own key full access so the panel can manage it — one call to onboard a tenant, a CI job or an internal tool.</p>
<?= table(['Field', 'Type', 'Description'], [
    ['<code>bucket</code>', 'string, optional', 'The bucket name, matching <code>^[a-z0-9][a-z0-9._-]{1,254}$</code>. Without it, a unique name is generated: <code>b-</code> and random hex.'],
    ['<code>scope</code>', 'string, optional', 'What the new key may do in its bucket: <code>read</code>, <code>read-write</code>, <code>write</code> or <code>full</code> (default <code>full</code>).'],
]) ?>
<?= code(<<<'TXT'
curl -sS -X POST "https://panel.example.com/api/buckets/provision" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"bucket":"customer-orders","scope":"read-write"}'
TXT, 'bash') ?>
<p>The answer, <code>201 Created</code>:</p>
<?= table(['Field', 'Description'], [
    ['<code>bucket</code>', 'The bucket created'],
    ['<code>region</code>', '<code>GARAGE_DEFAULT_REGION</code> of <code>panel/.env</code> — <code>johnny</code>'],
    ['<code>endpoint</code>', 'The public S3 URL, <code>GARAGE_ENDPOINT</code>'],
    ['<code>path_style</code>', '<code>true</code>: use path-style addressing'],
    ['<code>key_name</code>', 'The key’s name: the bucket name and a random suffix'],
    ['<code>scope</code>', 'The scope the key got'],
    ['<code>credentials</code>', '<code>access_key_id</code> and <code>secret_access_key</code>'],
    ['<code>env</code>', '<code>AWS_ACCESS_KEY_ID</code>, <code>AWS_SECRET_ACCESS_KEY</code>, <code>AWS_DEFAULT_REGION</code>, <code>AWS_ENDPOINT_URL</code>'],
]) ?>
<p>A bad name answers <code>422</code>. If the bucket is created but a later step fails, the answer is <code>500</code> with what was created so far and the error in <code>detail</code>.</p>

<h2 id="buckets">Buckets and their settings</h2>
<?= table(['Method', 'Path', 'What it does'], [
    $ep('GET', '/api/buckets', 'List buckets.'),
    $ep('POST', '/api/buckets', 'Create one: <code>{"name":"my-bucket"}</code>. System keys and keys for all buckets are granted on it.'),
    $ep('GET', '/api/buckets/{bucket}', 'Size, object count, quotas, and the keys that can use it, each with its <code>scope</code>.'),
    $ep('DELETE', '/api/buckets/{bucket}', 'Delete an empty bucket; <code>default</code> is protected. Its <a href="/docs/mirrors/#delete">mirror</a> is emptied and deleted with it, in the background: <code>GET …/mirror</code> says <code>removing</code>, then <code>404</code>.'),
    $ep('GET', '/api/buckets/{bucket}/settings', 'Usage, quotas, the CORS rule and the expiry rules, in one call.'),
    $ep('PUT', '/api/buckets/{bucket}/quotas', 'Admins. <code>{"max_size_gb": 10.5, "max_objects": null}</code> in steps of 0.25 GB, or <code>max_size</code> in bytes; <code>null</code> removes a limit.'),
    $ep('PUT', '/api/buckets/{bucket}/cors', '<code>{"origins":["https://app.example.com"],"methods":["GET","PUT"]}</code>; empty <code>origins</code> removes the rule.'),
    $ep('PUT', '/api/buckets/{bucket}/lifecycle', '<code>{"expire_days": 30, "expire_prefix": "tmp/", "abort_days": 7}</code>; <code>null</code> turns a rule off.'),
]) ?>

<p>A <a href="/docs/mirrors/">mirror</a> bucket answers <code>409</code> to deletion, quotas, CORS and expiry rules, and <code>422</code> to a key with more than <code>read</code> on it.</p>

<h2 id="public">Public buckets</h2>
<?= table(['Method', 'Path', 'What it does'], [
    $ep('GET', '/api/public-buckets', 'Every public bucket, with its addresses and cache.'),
    $ep('GET', '/api/buckets/{bucket}/public', 'One, with the state of the certificate of its domain (<code>ok</code> or <code>pending</code>).'),
    $ep('PUT', '/api/buckets/{bucket}/public', 'Make it public or change how: <code>{"domain":"cdn.example.com","cache_ttl":86400,"browser_ttl":3600,"rules":[{"match":"prefix","value":"/assets/","cache_ttl":31536000,"browser_ttl":31536000}]}</code>. Fields left out keep their value. <code>index_document</code> and <code>error_document</code> name your pages; <code>page_theme</code> (<code>auto</code>, <code>light</code>, <code>dark</code>) is the look of the <a href="/docs/public-buckets/#ready-made">ready-made</a> ones, and <code>ready_pages</code> in the answer says which of them visitors get now.'),
    $ep('POST', '/api/buckets/{bucket}/public/purge', '<code>{"paths":["/index.html","/assets/"]}</code>, or no paths for the whole cache.'),
    $ep('DELETE', '/api/buckets/{bucket}/public', 'Make it private: its addresses stop answering, its cache goes.'),
]) ?>

<h2 id="usage">Usage</h2>
<?= table(['Method', 'Path', 'What it does'], [
    $ep('GET', '/api/buckets/{bucket}/usage?range=24h', 'Size, objects and S3 calls per step over <code>24h</code>, <code>3d</code>, <code>7d</code> or <code>30d</code>, with the totals — what the Usage tab charts.'),
]) ?>

<h2 id="mirrors">Mirrors</h2>
<?= table(['Method', 'Path', 'What it does'], [
    $ep('GET', '/api/mirrors', 'Every mirror, with its rules, last run, next run and whether it is frozen.'),
    $ep('GET', '/api/buckets/{bucket}/mirror', 'The mirror of a bucket; <code>404</code> when it has none.'),
    $ep('POST', '/api/buckets/{bucket}/mirror', 'Turn it on: <code>{"rules":[{"every":"daily","at":"04:00","keep_days":7},{"every":"weekly","at":"05:00","day":7,"keep_days":60}]}</code>; without <code>rules</code>, every day at 04:00 for 7 days. The first copy starts at once.'),
    $ep('PUT', '/api/buckets/{bucket}/mirror', 'Replace the rules. <code>every</code> is <code>hourly</code>, <code>6h</code>, <code>12h</code>, <code>daily</code> or <code>weekly</code>; <code>day</code> 1–7 from Monday.'),
    $ep('POST', '/api/buckets/{bucket}/mirror/run', 'Run it now (<code>202</code>); <code>409</code> when it is running.'),
    $ep('POST', '/api/buckets/{bucket}/mirror/unlock', 'Unlock a frozen history.'),
    $ep('DELETE', '/api/buckets/{bucket}/mirror', 'Turn it off: <code>&lt;bucket&gt;-mirror</code>, its copy and its history are deleted in the background (<code>202</code>): the status is <code>removing</code> until they are gone, then <code>404</code>.'),
]) ?>

<h2 id="users">Users</h2>
<?= table(['Method', 'Path', 'What it does'], [
    $ep('GET', '/api/users', 'Every account: role, buckets (<code>null</code> for admins) and how many keys it made.'),
    $ep('POST', '/api/users', '<code>{"name":"Ada","email":"ada@example.org","role":"user","buckets":["site-backups"],"send_link":true}</code> — a <code>password</code>, or <code>send_link</code> to email a link to set one.'),
    $ep('GET', '/api/users/{user}', 'One account.'),
    $ep('PATCH', '/api/users/{user}', 'Change the fields sent: <code>name</code>, <code>email</code>, <code>role</code>, <code>password</code>, <code>buckets</code>. Not your own role.'),
    $ep('PUT', '/api/users/{user}/buckets', '<code>{"buckets":["media","site-backups"]}</code> — exactly these. The keys the user made lose access to the buckets taken away. Not the <code>default</code> bucket, not a mirror.'),
    $ep('POST', '/api/users/{user}/reset-link', 'Email a link to set a new password.'),
    $ep('DELETE', '/api/users/{user}', 'Delete the account and its tokens; <code>?delete_keys=1</code> its keys too. Not your own.'),
]) ?>

<h2 id="keys">Keys and scopes</h2>
<?= table(['Method', 'Path', 'What it does'], [
    $ep('GET', '/api/scopes', 'The four scopes and the Garage permissions behind each.'),
    $ep('GET', '/api/keys', 'List keys, with <code>all_buckets</code> and <code>scope</code> for the global ones; system keys are left out.'),
    $ep('POST', '/api/keys', 'Create a key and grant it: <code>{"name":"reports","access":"buckets","scope":"read","buckets":["media"]}</code>, or <code>"access":"all"</code>. The secret is returned once.'),
    $ep('GET', '/api/keys/{keyId}', 'One key, with the buckets it can use and their scopes.'),
    $ep('DELETE', '/api/keys/{keyId}', 'Delete a key.'),
    $ep('PUT', '/api/keys/{keyId}/all-buckets', '<code>{"scope":"read"}</code> — exactly this scope on every bucket, new ones included.'),
    $ep('DELETE', '/api/keys/{keyId}/all-buckets', 'Stop granting it on new buckets; what it has stays.'),
    $ep('POST', '/api/buckets/{bucket}/keys', 'Grant a key on one bucket: <code>{"key_id":"GK…","scope":"read-write"}</code> sets exactly that scope; <code>read</code> / <code>write</code> / <code>owner</code> flags add to what it has.'),
    $ep('DELETE', '/api/buckets/{bucket}/keys/{keyId}', 'Remove permissions: the flags to remove, in the query string or the body.'),
]) ?>

<h2 id="transfers">Connections, transfers and syncs</h2>
<?= table(['Method', 'Path', 'What it does'], [
    $ep('GET', '/api/providers', 'The providers and what each needs: endpoint, region, path-style.'),
    $ep('GET POST', '/api/connections', 'List connections; add one, an S3 account or an SFTP server. Secrets are never returned.'),
    $ep('GET PUT DELETE', '/api/connections/{id}', 'Read, change or delete one (<code>409</code> while a transfer or a sync uses it).'),
    $ep('POST', '/api/connections/{id}/check', 'Try the credentials: <code>{"reachable": true, "error": null}</code>.'),
    $ep('GET', '/api/connections/{id}/buckets', 'The provider’s buckets, or the SFTP server’s folders.'),
    $ep('GET POST', '/api/transfers', 'List transfers (<code>?status=</code>, <code>?sync_id=</code>, <code>?limit=</code>); start an import or an export.'),
    $ep('GET DELETE', '/api/transfers/{id}', 'Progress, counters and log — poll while <code>active</code> is true; remove a finished one.'),
    $ep('POST', '/api/transfers/{id}/cancel', 'Cancel a waiting or running transfer. Send <code>{"force": true}</code> to force a running transfer to stop, even after a normal cancellation request.'),
    $ep('POST', '/api/transfers/{id}/retry', 'Run it again; <code>{"for_real": true}</code> turns a dry run into a real one.'),
    $ep('GET POST', '/api/syncs', 'List syncs, with <code>scheduler_running</code>; create one with <code>interval_minutes</code>.'),
    $ep('GET PUT DELETE', '/api/syncs/{id}', 'A sync with its latest runs; change <code>interval_minutes</code> or <code>mode</code>, pause or resume with <code>enabled</code>; delete.'),
    $ep('POST', '/api/syncs/{id}/run', 'Run it now (<code>409</code> while a run is in progress).'),
]) ?>

<h3 id="example-sync">Example: a sync out to an SFTP server</h3>
<?= code(<<<'TXT'
API=https://panel.example.com/api; AUTH="Authorization: Bearer $TOKEN"

curl -s -X POST "$API/connections" -H "$AUTH" -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"name":"Office NAS","provider":"sftp","host":"nas.example.com","username":"backup","password":"…"}'

curl -s -X POST "$API/syncs" -H "$AUTH" -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"direction":"export","connection_id":1,"local_bucket":"media","remote_bucket":"backups/media","mode":"copy","interval_minutes":15}'

curl -s "$API/syncs/1" -H "$AUTH" -H 'Accept: application/json'   # .data.runs[0].status
TXT, 'bash') ?>

<h2 id="objects">Objects</h2>
<p>The API manages buckets, keys and transfers; it does not carry files. Read and write objects with the S3 API of the storage endpoint, using an access key — see <a href="/docs/connect/">Connect your apps</a>.</p>

<h2 id="requirements">Requirements</h2>
<p>The panel’s database needs Sanctum’s <code>personal_access_tokens</code> table — <code>php artisan migrate</code> after an upgrade, which the <a href="/docs/updates/">updater</a> does for you — and PHP must be allowed to run <code>sudo -u johnny /usr/local/bin/johnny</code>, as for the rest of the panel (<a href="/docs/security/#sudoers">the sudoers file</a>).</p>
<?php },
];
