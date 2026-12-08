<?php

declare(strict_types=1);

namespace Utopia\Video;

use Utopia\Video\Exception\Input;
use Utopia\Video\Exception\Runtime;
use Utopia\Video\Exception\Unsupported;

/**
 * A DRM provider: what turns one device's licence request into a licence.
 *
 * The provider never sees the media. The application encrypts with a key it
 * keeps, decides who may watch, and only then asks the provider to seal that
 * key for the device that asked. That is the whole contract, so a direct
 * account with one system and a vendor serving all of them look the same.
 *
 * Some providers can only license keys they made themselves. Those say so with
 * issues(), and the application asks them for the key before it encrypts.
 */
abstract class DRM
{
    protected ?Transport $transport = null;

    /**
     * Lowercase slug naming this provider.
     */
    abstract public function getName(): string;

    /**
     * The systems this provider licenses, by Protection's names for them.
     *
     * @return list<string>
     */
    abstract public function systems(): array;

    /**
     * The licence for one device request.
     *
     * @param  string  $system  The system the device asked through.
     * @param  string  $challenge  The request exactly as the device's DRM module
     *                             wrote it. Opaque here; only the provider reads it.
     * @param  Protection  $protection  The scheme and key the content was encrypted with.
     * @return string The licence, exactly as the device's DRM module expects it.
     *
     * @throws Unsupported When this provider does not license that system.
     * @throws Input When the request or the key cannot be licensed here.
     * @throws Runtime When the licence server fails or refuses.
     */
    abstract public function license(string $system, string $challenge, Protection $protection, ?Policy $policy = null): string;

    /**
     * Whether this provider has to make the content keys itself.
     *
     * Only one provider in a combination may, because every system has to
     * license the same key for one encrypted copy.
     */
    public function issues(): bool
    {
        return false;
    }

    /**
     * A key for one piece of content, in one scheme.
     *
     * Random unless the provider issues keys, in which case it is the
     * provider's. The IV comes with it when the scheme needs one.
     *
     * @param  string  $content  An identifier of the content, for providers that
     *                           derive or look keys up by it.
     */
    public function key(string $content, string $scheme): Key
    {
        return Key::random(iv: $scheme === Protection::CBCS);
    }

    /**
     * The certificate a device fetches before it can ask for a licence.
     *
     * Only FairPlay has one: an Apple device encrypts its request to it.
     *
     * @throws Unsupported
     */
    public function certificate(): string
    {
        throw new Unsupported($this->getName().' has no certificate for devices to fetch');
    }

    public function setTransport(Transport $transport): void
    {
        $this->transport = $transport;
    }

    protected function transport(): Transport
    {
        return $this->transport ??= new Transport\Curl();
    }

    /**
     * @throws Unsupported
     */
    protected function serves(string $system): void
    {
        if (! \in_array($system, $this->systems(), true)) {
            throw new Unsupported($this->getName().' does not license '.$system);
        }
    }

    /**
     * Raw bytes of a hex string this library already validated.
     */
    protected static function bytes(string $hex): string
    {
        return (string) \hex2bin($hex);
    }
}
