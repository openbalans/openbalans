<?php

declare(strict_types=1);

namespace Openbalans\Core\SignIns;

use JsonException;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Support\WebAuthn;
use Openbalans\Core\Installation\AppUrl;
use Openbalans\Core\Models\Passkey;
use ParagonIE\ConstantTime\Base64UrlSafe;
use SensitiveParameter;
use Throwable;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CredentialRecord;
use Webauthn\Exception\AuthenticatorResponseVerificationException;
use Webauthn\Exception\CounterException;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/** Whether a passkey signed our challenge (WebAuthn level 3). The only class that uses laravel/passkeys and webauthn-lib. */
final readonly class PasskeyCheck
{
    private const int MILLISECONDS = PasskeyChallenges::SECONDS * 1000;

    /** ES256 and RS256, which together every passkey has. */
    private const array ALGORITHMS = [-7, -257];

    public function __construct(private AppUrl $appUrl) {}

    /** The package signs people in without our runner, log and brakes, and an application around the core can discover it. */
    public static function closeOwnRoutes(): void
    {
        Passkeys::ignoreRoutes();
    }

    /**
     * What the browser passes to the passkey.
     *
     * @param  list<string>  $keys  IDs to choose from, for somebody who is known. Without them it tells nothing about who can sign in
     *
     * @throws JsonException
     */
    public function question(#[SensitiveParameter] string $challenge, array $keys = []): string
    {
        return json_encode(WebAuthn::toBrowserArray($this->options($challenge, $keys)), JSON_THROW_ON_ERROR);
    }

    /**
     * The same for a new passkey, which has to be one that signs in without an email address.
     *
     * @param  string  $handle  base64url of 32 random bytes, by which the passkey knows the person
     * @param  list<string>  $known  IDs of the passkeys that the person has
     *
     * @throws JsonException
     */
    public function registration(#[SensitiveParameter] string $challenge, string $handle, string $name, #[SensitiveParameter] string $email, array $known = []): string
    {
        return json_encode(WebAuthn::toBrowserArray($this->newOptions($challenge, $handle, $name, $email, $known)), JSON_THROW_ON_ERROR);
    }

    /** Null when it is no answer of a passkey. */
    public function read(#[SensitiveParameter] string $json): ?PasskeyAnswer
    {
        try {
            $credential = WebAuthn::fromJson($json, PublicKeyCredential::class);
        } catch (Throwable) {
            // The library throws all kinds of exceptions for input that is made up.
            return null;
        }

        $response = $credential->response;

        return $response instanceof AuthenticatorAssertionResponse || $response instanceof AuthenticatorAttestationResponse
            ? new PasskeyAnswer(Base64UrlSafe::encodeUnpadded($credential->rawId), $response->clientDataJSON->challenge, $response)
            : null;
    }

    /** The stored key with its new counter, or null when the signature, website, counter or check of the person is wrong. */
    public function accept(PasskeyAnswer $answer, string $storedKey): ?string
    {
        if (! $answer->response instanceof AuthenticatorAssertionResponse) {
            return null;
        }

        Passkeys::allowedOriginsUsing(fn (): array => [$this->appUrl->origin()]);
        $validator = WebAuthn::assertionValidator();

        try {
            $key = WebAuthn::fromJson($storedKey, CredentialRecord::class);
            $used = $validator->check($key, $answer->response, $this->options($answer->challenge), $this->appUrl->host(), $key->userHandle);
        } catch (AuthenticatorResponseVerificationException|CounterException) {
            return null;
        } catch (Throwable $fault) {
            // A made-up signature that breaks the decoding, or a damaged key or library: an administrator has to know of those.
            report($fault);

            return null;
        }

        return WebAuthn::toJson($used);
    }

    /**
     * The new key, or null when the website, the algorithm or the check of the person is wrong, or its ID does not fit.
     *
     * @return array{credential_id: string, credential: string}|null
     */
    public function register(PasskeyAnswer $answer, string $handle): ?array
    {
        if (! $answer->response instanceof AuthenticatorAttestationResponse) {
            return null;
        }

        Passkeys::allowedOriginsUsing(fn (): array => [$this->appUrl->origin()]);

        try {
            $key = WebAuthn::attestationValidator()->check($answer->response, $this->newOptions($answer->challenge, $handle), $this->appUrl->host());
        } catch (AuthenticatorResponseVerificationException) {
            return null;
        } catch (Throwable $fault) {
            report($fault);

            return null;
        }

        $id = Base64UrlSafe::encodeUnpadded($key->publicKeyCredentialId);

        return strlen($id) > Passkey::MAX_ID ? null : ['credential_id' => $id, 'credential' => WebAuthn::toJson($key)];
    }

    /** @param  list<string>  $known */
    private function newOptions(
        #[SensitiveParameter] string $challenge, string $handle, string $name = '', #[SensitiveParameter] string $email = '', array $known = [],
    ): PublicKeyCredentialCreationOptions {
        return PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create(id: $this->appUrl->host()),
            PublicKeyCredentialUserEntity::create($email, Base64UrlSafe::decodeNoPadding($handle), $name),
            $challenge,
            array_map(PublicKeyCredentialParameters::createPk(...), self::ALGORITHMS),
            AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED, residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            $this->descriptors($known),
            timeout: self::MILLISECONDS,
        );
    }

    /** @param  list<string>  $keys */
    private function options(#[SensitiveParameter] string $challenge, array $keys = []): PublicKeyCredentialRequestOptions
    {
        return PublicKeyCredentialRequestOptions::create(
            $challenge, $this->appUrl->host(), $this->descriptors($keys), userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED, timeout: self::MILLISECONDS,
        );
    }

    /**
     * @param  list<string>  $ids
     * @return list<PublicKeyCredentialDescriptor>
     */
    private function descriptors(array $ids): array
    {
        return array_map(fn (string $id): PublicKeyCredentialDescriptor => PublicKeyCredentialDescriptor::create('public-key', Base64UrlSafe::decodeNoPadding($id)), $ids);
    }
}
