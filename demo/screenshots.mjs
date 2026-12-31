// Capture the screenshots used by README.md and the docs site from the running demo.
//
//   bash demo/up.sh
//   npm --prefix demo install
//   node demo/screenshots.mjs [output-dir]      (default: docs/img)
//
// Uses the locally installed Google Chrome through playwright-core (no browser download).
// Set CHROME_PATH to use another Chromium build. Env overrides: JOHNNY_DEMO_PANEL_URL,
// JOHNNY_DEMO_EMAIL, JOHNNY_DEMO_PASSWORD.

import { chromium } from 'playwright-core';
import { mkdir } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const outDir = resolve(process.argv[2] ?? resolve(here, '../docs/img'));
const baseUrl = process.env.JOHNNY_DEMO_PANEL_URL ?? 'http://127.0.0.1:8099';
const email = process.env.JOHNNY_DEMO_EMAIL ?? 'demo@johnny.test';
const password = process.env.JOHNNY_DEMO_PASSWORD ?? 'johnny-demo';

const viewport = { width: 1280, height: 800 };

await mkdir(outDir, { recursive: true });

const browser = await chromium.launch(
  process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : { channel: 'chrome' },
);

async function newContext(theme = 'light') {
  const context = await browser.newContext({ viewport, deviceScaleFactor: 2, colorScheme: theme });
  await context.addInitScript((t) => {
    try { localStorage.setItem('theme', t); } catch (e) {}
  }, theme);
  return context;
}

async function login(page) {
  await page.goto(`${baseUrl}/login`);
  await page.fill('#email', email);
  await page.fill('#password', password);
  await Promise.all([page.waitForURL(/\/dashboard/), page.click('form[action$="/login"] button[type=submit]')]);
}

async function shot(page, name, { fullPage = true } = {}) {
  await page.evaluate(() => document.fonts.ready);
  const path = resolve(outDir, `${name}.jpg`);
  await page.screenshot({ path, fullPage, type: 'jpeg', quality: 85 });
  console.log(`  ✓ ${name}.jpg`);
}

// Destructive forms ask first in the panel's own dialog: submit, then confirm there.
async function confirmSubmit(page, button) {
  await button.click();
  await page.waitForSelector('#confirm-dialog[open]');
  await Promise.all([page.waitForLoadState('load'), page.click('#confirm-dialog [data-confirm-ok]')]);
}

// Pages behind "confirm it is you": the password once, then the page.
async function gotoConfirmed(page, url) {
  await page.goto(url);
  if (page.url().includes('confirm-password')) {
    await page.fill('#password', password);
    await Promise.all([page.waitForLoadState('load'), page.click('form[action$="/user/confirm-password"] button[type=submit]')]);
    await page.goto(url);
  }
}

// A PHP script of the demo, in the panel (demo/showcase.php, demo/attack.php).
function demoPhp(script, ...args) {
  const out = execFileSync('php', [resolve(here, script), ...args], { cwd: resolve(here, '../panel'), encoding: 'utf8' });
  process.stdout.write(out.split('\n').filter(Boolean).map((l) => `    ${l}\n`).join(''));
  return out;
}

// connection.jpg (a connection's page lists the provider's buckets live) is not taken here: a laptop has
// nothing to list. Transfers: a laptop has no other provider, so demo/showcase.php writes sample connections, syncs
// and an import at work into the panel's database; the pages render them as on a server.
async function transfers(page, staged) {
  const spaces = (staged.match(/spaces=(\d+)/) || [])[1] ?? '';
  await page.goto(`${baseUrl}/transfers`);
  await shot(page, 'transfers');

  await page.click('[data-dialog-open="#connection-dialog"]');
  await page.waitForSelector('#connection-dialog[open]');
  await page.fill('#conn-name', 'Office NAS');
  await page.selectOption('#conn-provider', 'sftp');
  await page.fill('#conn-host', 'nas.example.com');
  await page.fill('#conn-user', 'backup');
  await shot(page, 'sftp', { fullPage: false });
  await page.keyboard.press('Escape');

  await page.goto(`${baseUrl}/transfers/new?schedule=repeat&direction=import&connection=${spaces}`);
  await page.fill('#remote_bucket', 'cernusco-media');
  await page.fill('#local_bucket', 'media-library');
  await page.selectOption('#interval', '60').catch(() => {});
  await shot(page, 'transfer-new');

  await page.goto(`${baseUrl}/transfers/${(staged.match(/running=(\d+)/) || [])[1]}`);
  await shot(page, 'transfer');

  await page.goto(`${baseUrl}/syncs/${(staged.match(/sync=(\d+)/) || [])[1]}`);
  await shot(page, 'sync');
}

console.log(`Capturing ${baseUrl} → ${outDir}`);

// --- Sign-in page ---------------------------------------------------------
{
  const context = await newContext('light');
  const page = await context.newPage();
  await page.goto(`${baseUrl}/login`);
  await page.fill('#email', email);
  await shot(page, 'login', { fullPage: false });
  await context.close();
}

// --- Light theme pages ----------------------------------------------------
{
  const context = await newContext('light');
  const page = await context.newPage();
  await login(page);

  await page.goto(`${baseUrl}/dashboard?refresh=1`);
  await shot(page, 'dashboard');

  await page.goto(`${baseUrl}/buckets`);
  await shot(page, 'buckets');

  await page.goto(`${baseUrl}/buckets/website-assets`);
  await shot(page, 'objects');

  await page.goto(`${baseUrl}/buckets/website-assets?tab=keys`);
  await shot(page, 'permissions');

  await page.goto(`${baseUrl}/buckets/website-assets?tab=settings`);
  await shot(page, 'bucket-settings');

  // 2.3 and 2.4: usage, public, mirror, settings in sections, checks, notifications, users.
  await page.goto(`${baseUrl}/buckets/website-assets?tab=usage&range=7d`);
  await shot(page, 'usage');
  await page.goto(`${baseUrl}/buckets/website-assets?tab=public`);
  await shot(page, 'public');
  await page.goto(`${baseUrl}/buckets/db-backups?tab=mirror`);
  await shot(page, 'mirror');
  await page.goto(`${baseUrl}/buckets/media-library?tab=mirror`);
  await shot(page, 'mirror-new');
  await page.goto(`${baseUrl}/buckets/app-logs?tab=settings&section=expiry`);
  await page.evaluate(() => document.querySelectorAll('details.explain').forEach((d) => { d.open = true; }));
  await shot(page, 'expiry');
  await page.goto(`${baseUrl}/settings/backup-checks`);
  await shot(page, 'backup-checks-ok');
  await page.goto(`${baseUrl}/settings/notifications?tab=activity`);
  await shot(page, 'notifications');
  await gotoConfirmed(page, `${baseUrl}/settings/users`);
  await shot(page, 'users');
  await gotoConfirmed(page, `${baseUrl}/settings/sso`);
  await shot(page, 'sso');
  await gotoConfirmed(page, `${baseUrl}/audit-log`);
  await shot(page, 'audit', { fullPage: false });
  await page.goto(`${baseUrl}/settings?section=security`);
  await shot(page, 'settings-security');
  // The dialog of what cannot be undone: the name to type.
  await page.goto(`${baseUrl}/buckets/customer-exports?tab=settings&section=danger`);
  await page.click('.danger-row button[type=submit]');
  await page.waitForSelector('#confirm-dialog[open]');
  await page.fill('#confirm-type-input', 'customer-exp');
  await shot(page, 'confirm', { fullPage: false });
  await page.keyboard.press('Escape');

  // Create a read-only key for all buckets so the one-time credentials card is visible, then
  // remove it again.
  await page.goto(`${baseUrl}/keys`);
  await page.fill('#key_name', 'mobile-app');
  await page.check('input[name=access][value=all]');
  await page.selectOption('#key_scope', 'read');
  await Promise.all([page.waitForLoadState('load'), page.click('#create button[type=submit]')]);
  await page.waitForSelector('.card-highlight');
  await shot(page, 'keys');
  const row = page.locator('tr', { hasText: 'mobile-app' }).first();
  await confirmSubmit(page, row.locator('button.btn-danger'));

  // The page of a key, with its buckets and scopes.
  await page.goto(`${baseUrl}/keys`);
  await page.locator('tbody a.cell-main').first().click();
  await page.waitForLoadState('load');
  await shot(page, 'key');

  // A file open in the preview drawer.
  await page.goto(`${baseUrl}/buckets/media-library?tab=objects&prefix=photos/2026/09/`);
  await shot(page, 'photos', { fullPage: false });
  if (await page.locator('[data-fm-open]').count()) {
    await page.locator('[data-fm-open]').first().click();
    await page.waitForSelector('#fm-drawer:not([hidden])');
    await page.waitForTimeout(800);
    await shot(page, 'preview', { fullPage: false });
    // A link that expires: a week, created and ready to copy.
    await page.click('[data-fm-share]');
    await page.waitForSelector('#fm-share[open]');
    await page.selectOption('#fm-share-expires', { index: (await page.locator('#fm-share-expires option').count()) - 1 });
    await page.click('[data-share-create]');
    await page.waitForSelector('[data-share-result]:not([hidden])');
    await page.$eval('#fm-share-url', (el) => { el.setSelectionRange(0, 0); el.scrollLeft = 0; el.blur(); });
    await page.waitForTimeout(300);
    await shot(page, 'share', { fullPage: false });
    await page.keyboard.press('Escape');
  }

  await page.goto(`${baseUrl}/dashboard`);
  await page.keyboard.press('Control+k');
  await page.waitForSelector('dialog.palette[open]');
  await page.locator('.palette-input').fill('me');
  await page.waitForTimeout(500);
  await shot(page, 'palette', { fullPage: false });

  await page.goto(`${baseUrl}/updates`);
  await shot(page, 'updates');

  const staged = demoPhp('showcase.php', 'transfers');
  try {
    await transfers(page, staged);
  } catch (error) {
    console.log(`  ! transfers not captured: ${error.message.split('\n')[0]}`);
  }

  // Start 2FA enrolment (password confirmation, then QR code), capture, then cancel it.
  await page.goto(`${baseUrl}/settings?section=security`);
  await page.click('form[action$="/user/two-factor-authentication"] button[type=submit]');
  if (page.url().includes('confirm-password')) {
    await page.fill('#password', password);
    await Promise.all([page.waitForURL(/\/settings/), page.click('form[action$="/user/confirm-password"] button[type=submit]')]);
    await page.goto(`${baseUrl}/settings?section=security`);
    await page.click('form[action$="/user/two-factor-authentication"] button[type=submit]');
  }
  await page.waitForSelector('.qr-frame');
  await shot(page, 'settings');
  await page.locator('form[action$="/user/two-factor-authentication"]', { hasText: 'Cancel setup' }).locator('button').click();
  await page.locator('#confirm-dialog[open] [data-confirm-ok]').click();
  await page.waitForLoadState('load');

  await page.goto(`${baseUrl}/api/docs`);
  await page.waitForSelector('.opblock', { timeout: 30000 });
  await shot(page, 'api');

  await context.close();
}

// --- Dark theme -----------------------------------------------------------
{
  const context = await newContext('dark');
  const page = await context.newPage();
  await login(page);
  await page.goto(`${baseUrl}/dashboard`);
  await shot(page, 'dashboard-dark');
  await page.goto(`${baseUrl}/buckets/media-library?tab=objects&prefix=photos/2026/09/`);
  await shot(page, 'objects-dark', { fullPage: false });
  await page.goto(`${baseUrl}/transfers`);
  await shot(page, 'transfers-dark', { fullPage: false });
  demoPhp('showcase.php', 'clean');
  await page.goto(`${baseUrl}/buckets/website-assets?tab=usage`);
  await shot(page, 'usage-dark', { fullPage: false });
  await context.close();
}

// --- The night db-backups is emptied -------------------------------------
// demo/attack.php deletes every backup with the backup-agent key; the panel then does what it does on
// a server: the deletion alert, the mirror freezing its history, the checks failing.
if (!process.env.NO_ATTACK) {
  const context = await newContext('light');
  const page = await context.newPage();
  await login(page);
  const night = demoPhp('attack.php');
  await page.goto(`${baseUrl}/notifications`);
  await shot(page, 'bell', { fullPage: false });
  await page.goto(`${baseUrl}/buckets`);
  await shot(page, 'buckets-attack');
  await page.goto(`${baseUrl}/buckets/db-backups?tab=mirror`);
  await shot(page, 'mirror-frozen');
  await page.goto(`${baseUrl}/buckets/db-backups?tab=usage&range=24h`);
  await shot(page, 'usage-attack');
  await page.goto(`${baseUrl}/settings/backup-checks`);
  await shot(page, 'backup-checks');
  // What the attacker could not touch: last night's dumps, in the history of the mirror.
  const kept = (night.match(/history: (\S+)/) || [])[1] ?? 'history/';
  await page.goto(`${baseUrl}/buckets/db-backups-mirror?tab=objects&prefix=${encodeURIComponent(kept)}postgres/`);
  await shot(page, 'mirror-history');
  await context.close();
}

await browser.close();
console.log('Done.');
