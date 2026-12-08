<?php

declare(strict_types=1);

namespace Utopia\Video\DRM;

use SensitiveParameter;
use Utopia\Video\DRM;
use Utopia\Video\Exception\Input;
use Utopia\Video\Key;
use Utopia\Video\Policy;
use Utopia\Video\Protection;

/**
 * A PlayReady licence server, handed the device's request as it is.
 *
 * PlayReady devices speak SOAP to their licence server, so there is nothing
 * to wrap: the request is forwarded, and the answer returned. What differs
 * between servers is how they learn the key, which is why the endpoint is a
 * template. Its placeholders are filled in, URL-encoded, for each request:
 *
 * - `{kid}`: the key ID as a GUID string
 * - `{kid:base64}`: the key ID as PlayReady stores it (a little-endian GUID), base64
 * - `{key:base64}` and `{key:hex}`: the content key
 * - `{type}`: `aesctr` for cenc, `aescbc` for cbcs
 *
 * A server that takes the key in its URL, such as Microsoft's test server,
 * uses the key placeholders. A production server should not: give this class
 * the key seed the server holds instead. Keys are then derived from their IDs
 * on both sides, so the key never travels, and this provider issues the keys.
 */
final class PlayReady extends DRM
{
    /** The SOAP action of a licence request. */
    public const ACQUIRE = 'http://schemas.microsoft.com/DRM/2007/03/protocols/AcquireLicense';

    /**
     * Every placeholder an endpoint template may carry. Public, so an
     * application can validate a template as the URL it becomes.
     */
    public const PLACEHOLDERS = ['{kid}', '{kid:base64}', '{key:base64}', '{key:hex}', '{type}'];

    /** Bytes of a key seed the derivation uses. */
    private const SEED = 30;

    private readonly ?string $seed;

    /**
     * @param  string  $endpoint  The licence server URL, as a template.
     * @param  string|null  $seed  The key seed, base64, at least 30 bytes once decoded.
     *
     * @throws Input
     */
    public function __construct(
        private readonly string $endpoint,
        #[SensitiveParameter] ?string $seed = null,
    ) {
        $scheme = \strtolower((string) \parse_url(\strtr($endpoint, \array_fill_keys(self::PLACEHOLDERS, 'x')), PHP_URL_SCHEME));

        if ($scheme !== 'https' && $scheme !== 'http') {
            throw new Input('A PlayReady licence server is an http(s) URL');
        }

        $rest = \str_replace(self::PLACEHOLDERS, '', $endpoint);

        if (\str_contains($rest, '{') || \str_contains($rest, '}')) {
            throw new Input('A PlayReady endpoint may only use '.\implode(', ', self::PLACEHOLDERS));
        }

        if ($seed !== null) {
            $decoded = \base64_decode($seed, true);

            if ($decoded === false || \strlen($decoded) < self::SEED) {
                throw new Input('A PlayReady key seed is base64 of at least '.self::SEED.' bytes');
            }

            $seed = $decoded;
        }

        $this->seed = $seed;
    }

    public function getName(): string
    {
        return Protection::PLAYREADY;
    }

    public function systems(): array
    {
        return [Protection::PLAYREADY];
    }

    public function issues(): bool
    {
        return $this->seed !== null;
    }

    /**
     * With a seed, a key whose value the licence server can derive from its ID
     * alone; without one, a random key.
     */
    public function key(string $content, string $scheme): Key
    {
        if ($this->seed === null) {
            return parent::key($content, $scheme);
        }

        $id = \bin2hex(\random_bytes(16));

        return new Key(
            $id,
            self::derive($this->seed, $id),
            $scheme === Protection::CBCS ? \bin2hex(\random_bytes(16)) : null,
        );
    }

    public function license(string $system, string $challenge, Protection $protection, ?Policy $policy = null): string
    {
        $this->serves($system);

        $key = $protection->key;

        // A server that derives keys from the seed would derive a different
        // one, and the device would be handed a licence that opens nothing.
        if ($this->seed !== null && self::derive($this->seed, $key->id) !== $key->value()) {
            throw new Input('PlayReady can only license keys it derived from its seed; this one was made elsewhere');
        }

        $url = \strtr($this->endpoint, [
            '{kid}' => \rawurlencode($key->uuid()),
            '{kid:base64}' => \rawurlencode(\base64_encode(self::guid(self::bytes($key->id)))),
            '{key:base64}' => \rawurlencode(\base64_encode(self::bytes($key->value()))),
            '{key:hex}' => $key->value(),
            '{type}' => $protection->scheme === Protection::CBCS ? 'aescbc' : 'aesctr',
        ]);

        return $this->transport()->post($url, $challenge, [
            'Content-Type' => 'text/xml; charset=utf-8',
            'SOAPAction' => '"'.self::ACQUIRE.'"',
        ]);
    }

    /**
     * PlayReady's key seed derivation: the content key for a key ID, as hex.
     *
     * Three SHA-256 digests over the first 30 bytes of the seed and the key ID
     * in PlayReady's byte order, folded together by XOR.
     *
     * @see https://learn.microsoft.com/en-us/playready/specifications/playready-key-seed
     */
    public static function derive(#[SensitiveParameter] string $seed, string $kid): string
    {
        $truncated = \substr($seed, 0, self::SEED);
        $id = self::guid(self::bytes($kid));

        $a = \hash('sha256', $truncated.$id, true);
        $b = \hash('sha256', $truncated.$id.$truncated, true);
        $c = \hash('sha256', $truncated.$id.$truncated.$id, true);

        $key = '';

        for ($i = 0; $i < 16; $i++) {
            $key .= \chr(
                \ord($a[$i]) ^ \ord($a[$i + 16])
                ^ \ord($b[$i]) ^ \ord($b[$i + 16])
                ^ \ord($c[$i]) ^ \ord($c[$i + 16])
            );
        }

        return \bin2hex($key);
    }

    /**
     * A key ID in PlayReady's byte order: a GUID whose first three fields are
     * little-endian, where Common Encryption writes all sixteen bytes in order.
     */
    public static function guid(string $bytes): string
    {
        return \strrev(\substr($bytes, 0, 4)).\strrev(\substr($bytes, 4, 2)).\strrev(\substr($bytes, 6, 2)).\substr($bytes, 8);
    }
}
