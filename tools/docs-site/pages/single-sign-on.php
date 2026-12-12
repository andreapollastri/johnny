<?php

return [
    'path' => '/docs/single-sign-on/',
    'title' => 'Single sign-on',
    'description' => 'Sign in to Johnny with Checkin, Microsoft Entra ID, Google, Okta, Keycloak, Authentik, Pocket ID, Zitadel or any OpenID Connect provider: who gets in, with which role, and the second factor.',
    'lead' => 'People sign in with the account of your organisation: the provider says who they are, and answers for the second factor unless you ask for Johnny’s own too.',
    'og' => ['title' => 'One account, {every door}', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<h2 id="providers">Add a provider</h2>
<p><strong>Settings → Single sign-on</strong> (administrators) connects any OpenID Connect provider. Presets fill in the usual values for <strong>Checkin, Microsoft Entra ID, Google, Okta, Keycloak, Authentik, Pocket ID and Zitadel</strong>; any other provider works from its issuer address.</p>
<ol>
  <li><strong>Add a provider</strong>, pick its preset, and register the <strong>callback address</strong> it shows at the provider: <code>https://your-johnny/auth/sso/{name}/callback</code>.</li>
  <li>Paste the <strong>client ID</strong> and the <strong>secret</strong> (none for a public client: PKCE is always used). <strong>Test the connection</strong> reads the provider's configuration and keys without signing anybody in.</li>
  <li>Decide <strong>who gets in</strong>: only the people who already have an account, or everyone the provider vouches for — optionally only from some email domains.</li>
</ol>
<?= shot('sso', 'Single sign-on: a Checkin provider with its callback address, and the switch for single sign-on only') ?>
<?= shot('login', 'The sign-in page: Continue with Checkin, a passkey, or the email and password') ?>
<p>Sign-in uses the Authorization Code flow with PKCE, a <code>state</code> and a <code>nonce</code>; ID tokens are verified against the provider's published keys (RS256, ES256…), their issuer, audience and expiry. An account is found by its email only when the provider says the address is verified (or when you trust its addresses), and by the provider's subject from then on, so a changed email at the provider does not move the sign-in to somebody else.</p>

<h2 id="roles">Roles</h2>
<p>Accounts are <a href="/docs/users/">admins or users</a>. Who may sign in is decided by the provider — with Checkin, by assigning the people to the application — and, here, by <strong>Create accounts at first sign-in</strong> and the <strong>allowed email domains</strong>. An account created at its first sign-in gets the <strong>default role</strong> of the provider (<em>user</em>, unless you change it), with no bucket yet: an admin assigns them.</p>
<p>To take the role from the provider, name the <strong>claim that carries roles</strong> (<code>roles</code>, <code>groups</code>…) and the values that mean <em>admin</em> and <em>user</em>. With <strong>Update the role at every sign-in</strong> a change at the provider follows at the next sign-in; the last admin is never turned into a user.</p>

<h2 id="second-factor">The second factor</h2>
<p>By default the provider answers for the second factor — Checkin asks for a passkey, the authenticator app or a code by email, and says so in the token. Turn on <strong>Still ask for our second factor</strong> to also ask for the one set up in Johnny, after the provider. <strong>Sign out at the provider too</strong> ends the session there as well when people sign out of Johnny.</p>

<h2 id="only">Single sign-on only</h2>
<p><strong>Single sign-on only</strong> leaves passwords and passkeys to the administrators, at <code>/login?local=1</code>, as the way back in when the provider is not available: everyone else signs in with the account of the organisation. It turns itself off when the last provider is removed or disabled, so nobody is locked out.</p>

<h2 id="environment">In the environment</h2>
<p>One provider can be described in <code>.env</code> instead of the interface — handy for installations set up as code; it shows as read-only.</p>
<?= code('SSO_OIDC_NAME=Checkin
SSO_OIDC_ISSUER=https://checkin.example.com
SSO_OIDC_CLIENT_ID=
SSO_OIDC_CLIENT_SECRET=
SSO_OIDC_SCOPES="openid profile email"
SSO_OIDC_CREATE_USERS=true
SSO_OIDC_ALLOWED_DOMAINS=example.com
SSO_OIDC_REQUIRES_SECOND_FACTOR=false
SSO_OIDC_LOGOUT_AT_PROVIDER=true', 'dotenv') ?>
<p>Providers must be reached over HTTPS; plain HTTP is accepted for a provider on the same machine, or everywhere with <code>SSO_ALLOW_INSECURE_HTTP=true</code> — for development only.</p>
<?php },
];
