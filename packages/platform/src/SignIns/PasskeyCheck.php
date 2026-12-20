<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use JsonException;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Support\WebAuthn;
use Openbalans\Platform\Installation\AppUrl;
use ParagonIE\ConstantTime\Base64UrlSafe;
use SensitiveParameter;
use Throwable;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CredentialRecord;
use Webauthn\Exception\AuthenticatorResponseVerificationException;
use Webauthn\Exception\CounterException;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialRequestOptions;

/** Whether a passkey signed our challenge (WebAuthn level 3). The only class that uses laravel/passkeys and webauthn-lib. */
final readonly class PasskeyCheck
{
    private const int MILLISECONDS = PasskeyRoute::CHALLENGE_SECONDS * 1000;

    public function __construct(private AppUrl $appUrl) {}

    /**
     * What the browser passes to the passkey. It names no keys, so it tells nothing about who can sign in.
     *
     * @throws JsonException
     */
    public function question(#[SensitiveParameter] string $challenge): string
    {
        return json_encode(WebAuthn::toBrowserArray($this->options($challenge)), JSON_THROW_ON_ERROR);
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

        return $credential->response instanceof AuthenticatorAssertionResponse
            ? new PasskeyAnswer(Base64UrlSafe::encodeUnpadded($credential->rawId), $credential->response->clientDataJSON->challenge, $credential->response)
            : null;
    }

    /** The stored key with its new counter, or null when the signature, website, counter or check of the person is wrong. */
    public function accept(PasskeyAnswer $answer, string $storedKey): ?string
    {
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

    private function options(#[SensitiveParameter] string $challenge): PublicKeyCredentialRequestOptions
    {
        return PublicKeyCredentialRequestOptions::create(
            $challenge, $this->appUrl->host(), userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED, timeout: self::MILLISECONDS,
        );
    }
}
