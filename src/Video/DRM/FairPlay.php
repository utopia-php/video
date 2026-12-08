<?php

declare(strict_types=1);

namespace Utopia\Video\DRM;

use SensitiveParameter;
use Utopia\Video\DRM;
use Utopia\Video\Exception\Input;
use Utopia\Video\Exception\Unsupported;
use Utopia\Video\Policy;
use Utopia\Video\Protection;

/**
 * Apple FairPlay Streaming, with the credentials Apple issues an account: the
 * application certificate, its private key and the application secret key.
 *
 * There is no licence server to call. An Apple device encrypts its request to
 * the certificate, and the licence is built here with the private key and the
 * secret. Building it needs Apple's key server module, which is distributed
 * only to approved accounts, so this release holds the credentials and serves
 * the certificate, and refuses to build licences.
 */
final class FairPlay extends DRM
{
    /**
     * @param  string  $certificate  The application certificate, DER. Public: every
     *                               device fetches it.
     * @param  string  $key  The certificate's private key, PEM.
     * @param  string  $secret  The application secret key, 32 hex characters.
     *
     * @throws Input
     */
    public function __construct(
        private readonly string $certificate,
        #[SensitiveParameter] private readonly string $key,
        #[SensitiveParameter] private readonly string $secret,
    ) {
        if ($certificate === '') {
            throw new Input('A FairPlay certificate is required');
        }

        if (! \str_contains($key, '-----BEGIN') || ! \str_contains($key, 'PRIVATE KEY-----')) {
            throw new Input('A FairPlay private key is PEM');
        }

        if (\strlen($secret) !== 32 || ! \ctype_xdigit($secret)) {
            throw new Input('A FairPlay application secret key is 32 hex characters');
        }
    }

    public function getName(): string
    {
        return Protection::FAIRPLAY;
    }

    public function systems(): array
    {
        return [Protection::FAIRPLAY];
    }

    public function certificate(): string
    {
        return $this->certificate;
    }

    public function license(string $system, string $challenge, Protection $protection, ?Policy $policy = null): string
    {
        $this->serves($system);

        throw new Unsupported('FairPlay licences need Apple\'s key server module, which this release does not include');
    }
}
