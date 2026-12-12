<?php

namespace App\Mirror;

use App\Services\JohnnyCliService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Johnny's own key for mirrors, `johnny-mirror`: the only key that can write to a mirror bucket.
 * It reads the mirrored buckets and is never shown, listed or handed to an app; its secret is kept
 * encrypted in the panel database.
 */
class MirrorKey
{
    public const NAME = 'johnny-mirror';

    private const ID = 'mirror.key_id';

    private const SECRET = 'mirror.key_secret';

    /** @var array{id: string, secret: string}|null */
    private ?array $cached = null;

    public function __construct(private JohnnyCliService $johnny) {}

    /**
     * The key, created the first time a mirror is turned on.
     *
     * @return array{id: string, secret: string}
     */
    public function credentials(): array
    {
        return $this->cached ??= $this->load();
    }

    /**
     * @return array{id: string, secret: string}
     */
    private function load(): array
    {
        $rows = DB::table('settings')->whereIn('key', [self::ID, self::SECRET])->pluck('value', 'key');
        $id = (string) ($rows[self::ID] ?? '');

        if ($id !== '' && filled($rows[self::SECRET] ?? null)) {
            try {
                $secret = Crypt::decryptString((string) $rows[self::SECRET]);

                if ($this->johnny->resolveCanonicalKeyId($id) !== null) {
                    return ['id' => $id, 'secret' => $secret];
                }
            } catch (\Throwable) {
                // APP_KEY changed, or the key was deleted from the CLI: make a new one.
            }
        }

        foreach ($this->johnny->listAllKeys() as $key) {
            if ($key['name'] === self::NAME) {
                $this->johnny->deleteKey($key['id']); // its secret is lost
            }
        }

        $result = $this->johnny->createKey(self::NAME);
        $created = $result->successful() ? $this->johnny->parseKeyCreateOutput($result->output()) : null;

        if ($created === null) {
            throw new RuntimeException($this->johnny->errorDetail($result, 'The mirror key could not be created.'));
        }

        foreach ([self::ID => $created['access_key_id'], self::SECRET => Crypt::encryptString($created['secret_access_key'])] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        }

        return ['id' => $created['access_key_id'], 'secret' => $created['secret_access_key']];
    }

    /** The id of the key, when it exists; no CLI call. */
    public static function id(): ?string
    {
        try {
            return DB::table('settings')->where('key', self::ID)->value('value') ?: null;
        } catch (\Throwable) {
            return null;
        }
    }
}
