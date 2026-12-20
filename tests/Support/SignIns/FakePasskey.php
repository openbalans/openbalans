<?php

declare(strict_types=1);

namespace Tests\Support\SignIns;

use Illuminate\Support\Facades\Date;
use Laravel\Passkeys\Support\WebAuthn;
use Openbalans\Platform\Models\Passkey;
use Openbalans\Platform\Models\User;
use OpenSSLAsymmetricKey;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\Uid\Uuid;
use Webauthn\CredentialRecord;
use Webauthn\TrustPath\EmptyTrustPath;

/** A passkey as a phone would hold it, with a key of its own (P-256). Signs by hand, so a mistake in the library does not hide itself. */
final readonly class FakePasskey
{
    private const int PRESENT = 1;

    private const int VERIFIED = 4;

    private OpenSSLAsymmetricKey $key;

    public string $id;

    public string $handle;

    public function __construct(?string $id = null)
    {
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->id = $id ?? random_bytes(32);
        $this->handle = random_bytes(32);
    }

    /** What registering will store, which no action does yet. */
    public function belongsTo(User $user, int $counter = 0): Passkey
    {
        $key = openssl_pkey_get_details($this->key)['ec'];
        // COSE: an elliptic curve key (1: 2) for ES256 (3: -7) on P-256 (-1: 1), with its point.
        $public = "\xa5\x01\x02\x03\x26\x20\x01\x21\x58\x20".str_pad($key['x'], 32, "\0", STR_PAD_LEFT)."\x22\x58\x20".str_pad($key['y'], 32, "\0", STR_PAD_LEFT);
        $record = CredentialRecord::create($this->id, 'public-key', [], 'none', EmptyTrustPath::create(), Uuid::fromString('00000000-0000-0000-0000-000000000000'), $public, $this->handle, $counter);

        return Passkey::query()->create(['user_id' => $user->id, 'name' => 'Invented phone', 'credential_id' => Base64UrlSafe::encodeUnpadded($this->id), 'credential' => WebAuthn::toJson($record), 'created_at' => Date::now()]);
    }

    /** @param  string  $options  of sign_in.start_passkey */
    public function answer(
        string $options, string $origin = 'http://localhost', string $website = 'localhost', bool $isVerified = true, int $counter = 0, string $type = 'webauthn.get', bool $isTampered = false, ?string $handle = null,
    ): string {
        $client = json_encode(['type' => $type, 'challenge' => json_decode($options, true)['challenge'], 'origin' => $origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
        $data = hash('sha256', $website, true).chr(self::PRESENT | ($isVerified ? self::VERIFIED : 0)).pack('N', $counter);
        openssl_sign($data.hash('sha256', $client, true), $signature, $this->key, OPENSSL_ALGO_SHA256);
        $id = Base64UrlSafe::encodeUnpadded($this->id);

        return json_encode(['id' => $id, 'rawId' => $id, 'type' => 'public-key', 'response' => [
            'clientDataJSON' => Base64UrlSafe::encodeUnpadded($client),
            'authenticatorData' => Base64UrlSafe::encodeUnpadded($isTampered ? substr($data, 0, -1)."\x09" : $data),
            'signature' => Base64UrlSafe::encodeUnpadded($signature),
            'userHandle' => Base64UrlSafe::encodeUnpadded($handle ?? $this->handle),
        ]]);
    }

    /** PKCS#8, for the virtual passkey of a browser test. */
    public function privateKey(): string
    {
        openssl_pkey_export($this->key, $pem);

        return (string) preg_replace('/-----[A-Z ]+-----|\s/', '', $pem);
    }
}
