<?php

return [
    'path' => '/docs/audit-log/',
    'title' => 'Audit log',
    'description' => 'Who signed in, who tried, and who changed what in Johnny: filters, details, CSV export, and the rules that keep it within the GDPR.',
    'lead' => 'Every sign-in, every failed attempt and every change, with who made it and from where — kept for a year, then gone.',
    'og' => ['title' => 'Who did {what}, and when', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<h2 id="what">What it records</h2>
<p><strong>Settings → Audit log</strong> (administrators) lists, newest first:</p>
<ul>
  <li><strong>Access</strong> — sign-ins and sign-outs (with the way in: password, passkey, single sign-on), failed attempts and lockouts, second factors switched on and off, passkeys added and removed, recovery codes, password resets, refused single sign-on attempts.</li>
  <li><strong>Actions</strong> — every change made through the panel to buckets, their settings, keys and their grants, objects, operations in the background (who started or stopped one, and how it ended), connections, transfers and syncs, API tokens, single sign-on providers and updates, with the values before and after; accounts created and roles changed by single sign-on; exports of the audit log itself.</li>
</ul>
<p>Each entry says who did it (or the address that was typed, for a failed attempt), on what, from which address and with which browser. Filter by kind, event, person, address and dates; open an entry for its details; <strong>Export CSV</strong> downloads what the filters show.</p>
<?= shot('audit', 'The audit log: sign-ins, a lockout, single sign-on and the changes of the administrators') ?>

<h2 id="gdpr">Kept the way the GDPR asks</h2>
<?= table(['', 'How'], [
    ['Retention', 'Entries older than <code>AUDIT_RETENTION_DAYS</code> (365) are deleted every night by the scheduler (<code>model:prune</code>).'],
    ['Addresses', '<code>AUDIT_MASK_IP=true</code> keeps only the network: IPv4 /24, IPv6 /48. <code>AUDIT_STORE_USER_AGENT=false</code> keeps no browser.'],
    ['Secrets', 'Passwords, tokens, client secrets, recovery codes and codes by email never reach an entry.'],
    ['Erasure', 'Deleting an account replaces its name and email with a pseudonym (<code>Deleted account #…</code>) and drops address and browser, in every entry about it and in the failed attempts typed with its address: what happened stays, who it was does not.'],
]) ?>
<p>Turn the log off with <code>AUDIT_ENABLED=false</code> — not recommended: it is how you answer “who did this?” and how you notice someone guessing passwords.</p>
<?php },
];
