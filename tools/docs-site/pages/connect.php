<?php

return [
    'path' => '/docs/connect/',
    'title' => 'Connect your apps to Johnny',
    'nav' => 'Connect your apps',
    'h1' => 'Point your app at it',
    'description' => 'Use Johnny from Laravel’s s3 disk, the AWS CLI, rclone, Python (boto3) and Node.js: the endpoint, region johnny and path-style addressing.',
    'lead' => 'Johnny is S3: any client works with three settings — the <strong>endpoint</strong> (your S3 hostname over HTTPS), the <strong>region</strong> <code>johnny</code>, and <strong>path-style</strong> addressing — and an access key. The panel’s <em>Connect</em> tab, and every new key, give you these lines ready to paste.',
    'og' => ['title' => 'Point your app at it', 'kicker' => 'Docs · Use it'],
    'body' => function () { ?>

<?= table(['Setting', 'Value'], [
    ['Endpoint', '<code>https://s3.example.com</code> — the hostname you gave the installer'],
    ['Region', '<code>johnny</code>'],
    ['Addressing', 'Path-style: <code>https://s3.example.com/&lt;bucket&gt;/&lt;key&gt;</code>'],
    ['Credentials', 'An <a href="/docs/access-keys/">access key</a> — its ID starts with <code>GK</code> — and its secret'],
]) ?>

<h2 id="laravel">Laravel</h2>
<p>Laravel’s <code>s3</code> disk works as it is. Install the Flysystem adapter:</p>
<?= code(<<<'TXT'
composer require league/flysystem-aws-s3-v3 "^3.0" --with-all-dependencies
TXT, 'bash') ?>
<p>and set the disk in <code>.env</code>:</p>
<?= code(<<<'TXT'
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=GK31c9d2a7e5b84f60a1d7c3e9
AWS_SECRET_ACCESS_KEY=…
AWS_DEFAULT_REGION=johnny
AWS_BUCKET=media-library
AWS_ENDPOINT=https://s3.example.com
AWS_USE_PATH_STYLE_ENDPOINT=true
TXT, 'dotenv') ?>
<p>Then use <code>Storage</code> as with any S3 bucket — including temporary URLs, which are presigned URLs:</p>
<?= code(<<<'TXT'
use Illuminate\Support\Facades\Storage;

Storage::put('avatars/'.$user->id.'.jpg', $contents);
$url = Storage::temporaryUrl('invoices/2026/0042.pdf', now()->addMinutes(30));
TXT, 'php') ?>
<?= callout('<p>For a bucket per tenant, the <a href="/docs/api/#provisioning">provisioning API</a> returns these values as an <code>env</code> map, ready to store with the tenant.</p>', 'tip') ?>

<h2 id="aws-cli">AWS CLI</h2>
<?= code(<<<'TXT'
export AWS_ACCESS_KEY_ID=GK31c9d2a7e5b84f60a1d7c3e9
export AWS_SECRET_ACCESS_KEY=…
export AWS_DEFAULT_REGION=johnny
export AWS_ENDPOINT_URL=https://s3.example.com
aws s3 ls s3://media-library
aws s3 cp ./report.pdf s3://media-library/reports/report.pdf
TXT, 'bash') ?>
<p>Recent versions of the AWS CLI read <code>AWS_ENDPOINT_URL</code>; with an older one, add <code>--endpoint-url https://s3.example.com</code> to each command.</p>

<h2 id="rclone">rclone</h2>
<?= code(<<<'TXT'
[johnny]
type = s3
provider = Other
access_key_id = GK31c9d2a7e5b84f60a1d7c3e9
secret_access_key = …
endpoint = https://s3.example.com
region = johnny
force_path_style = true
TXT, 'ini', '~/.config/rclone/rclone.conf') ?>
<?= code(<<<'TXT'
rclone ls johnny:media-library
rclone sync ./site johnny:website-assets --progress
TXT, 'bash') ?>

<h2 id="python">Python</h2>
<?= code(<<<'TXT'
import boto3

s3 = boto3.client(
    "s3",
    endpoint_url="https://s3.example.com",
    region_name="johnny",
    aws_access_key_id="GK31c9d2a7e5b84f60a1d7c3e9",
    aws_secret_access_key="…",
)
s3.upload_file("report.pdf", "media-library", "reports/report.pdf")
TXT, 'python') ?>

<h2 id="node">Node.js</h2>
<?= code(<<<'TXT'
import { S3Client, PutObjectCommand } from "@aws-sdk/client-s3";

const s3 = new S3Client({
  endpoint: "https://s3.example.com",
  region: "johnny",
  forcePathStyle: true,
  credentials: { accessKeyId: "GK31c9d2a7e5b84f60a1d7c3e9", secretAccessKey: "…" },
});
await s3.send(new PutObjectCommand({ Bucket: "media-library", Key: "hello.txt", Body: "hello" }));
TXT, 'js') ?>

<h2 id="browser-uploads">Uploads straight from the browser</h2>
<p>To let a web page upload to a bucket without going through your server, sign a <code>PUT</code> URL on the server (<code>Storage::temporaryUploadUrl()</code> in Laravel, <code>getSignedUrl</code> with a <code>PutObjectCommand</code> in Node), then allow the page’s origin and <code>PUT</code> in the bucket’s <a href="/docs/buckets/#cors">CORS rule</a>.</p>

<h2 id="troubleshooting">When it does not connect</h2>
<ul>
  <li><strong>The bucket name ends up in the hostname</strong> (<code>media-library.s3.example.com</code>): path-style is off. Turn it on.</li>
  <li><strong><code>AccessDenied</code></strong>: the key has no scope on that bucket, or not the one the request needs — reading with a write-only key, changing CORS without full control. See <a href="/docs/access-keys/#scopes">scopes</a>.</li>
  <li><strong>A signature error</strong>: the region is not <code>johnny</code>, or the secret is wrong.</li>
  <li><strong>A page in the browser instead of the file</strong>: requests without credentials get a page that says how to connect, with your endpoint ready to copy, instead of S3’s XML. The file is private: <a href="/docs/buckets/#objects">share a link</a> to it, or make its bucket <a href="/docs/public-buckets/">public</a>.</li>
</ul>
<?php },
];
