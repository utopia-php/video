<?php

declare(strict_types=1);

namespace Utopia\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Utopia\Tests\Providers;
use Utopia\Video\DRM;
use Utopia\Video\DRM\PlayReady;
use Utopia\Video\Exception\Input;
use Utopia\Video\Key;
use Utopia\Video\Protection;

class PlayReadyTest extends Providers
{
    /** Microsoft's published test key seed. */
    private const SEED = 'XVBovsmzhP9gRIZxWfFta3VVRPzVEWmJsazEJ46I';

    private const KID = '9f3c1a0e5b7d4c2a8e6f0d1b2a3c4d5e';

    private const VALUE = '6b2f8e4c1a9d7e3f5b0c2d4e6f8a1b3c';

    protected function provider(): DRM
    {
        return new PlayReady('https://playready.example.test/rightsmanager.asmx');
    }

    /**
     * Shaka Packager wrote this key ID into the PlayReady header of a package
     * encrypted with 9f3c1a0e…, which is independent proof of the byte order.
     */
    public function testWritesKeyIdsInPlayReadyByteOrder(): void
    {
        $this->assertSame('Dho8n31bKkyObw0bKjxNXg==', \base64_encode(PlayReady::guid((string) \hex2bin(self::KID))));
    }

    /**
     * The vector was computed with a separate Python implementation of the
     * published algorithm, not with this code.
     */
    public function testDerivesTheKeyTheSeedPromises(): void
    {
        $this->assertSame(
            'f6f6d3613fd602121c550b6cd0c8207e',
            PlayReady::derive((string) \base64_decode(self::SEED, true), self::KID),
        );
    }

    public function testForwardsTheRequestAsItIs(): void
    {
        $transport = new FakeTransport('<soap:Envelope>licence</soap:Envelope>');
        $provider = new PlayReady('https://playready.example.test/rightsmanager.asmx?cfg=(kid:{kid},ck:{key:base64},ckt:{type})');
        $provider->setTransport($transport);

        $license = $provider->license(Protection::PLAYREADY, '<challenge/>', $this->protection(Protection::CBCS, new Key(self::KID, self::VALUE, \str_repeat('a', 32))));

        $this->assertSame('<soap:Envelope>licence</soap:Envelope>', $license);
        $this->assertSame('<challenge/>', $transport->sent[0]['body']);
        $this->assertSame('text/xml; charset=utf-8', $transport->sent[0]['headers']['Content-Type']);
        $this->assertSame('"'.PlayReady::ACQUIRE.'"', $transport->sent[0]['headers']['SOAPAction']);
        $this->assertSame(
            'https://playready.example.test/rightsmanager.asmx?cfg=(kid:9f3c1a0e-5b7d-4c2a-8e6f-0d1b2a3c4d5e,ck:ay%2BOTBqdfj9bDC1Ob4obPA%3D%3D,ckt:aescbc)',
            $transport->sent[0]['url'],
        );
    }

    public function testFillsEveryPlaceholder(): void
    {
        $transport = new FakeTransport('ok');
        $provider = new PlayReady('https://playready.example.test/?a={kid:base64}&b={key:hex}&c={type}');
        $provider->setTransport($transport);

        $provider->license(Protection::PLAYREADY, '<challenge/>', $this->protection(key: new Key(self::KID, self::VALUE)));

        $this->assertSame(
            'https://playready.example.test/?a=Dho8n31bKkyObw0bKjxNXg%3D%3D&b='.self::VALUE.'&c=aesctr',
            $transport->sent[0]['url'],
        );
    }

    public function testWithASeedIssuesKeysItCanDerive(): void
    {
        $provider = new PlayReady('https://playready.example.test/', self::SEED);
        $key = $provider->key('content', Protection::CENC);

        $this->assertTrue($provider->issues());
        $this->assertSame(PlayReady::derive((string) \base64_decode(self::SEED, true), $key->id), $key->value());
    }

    public function testWithoutASeedIssuesNothing(): void
    {
        $this->assertFalse($this->provider()->issues());
    }

    public function testWithASeedRefusesAKeyMadeElsewhere(): void
    {
        $provider = new PlayReady('https://playready.example.test/', self::SEED);
        $provider->setTransport(new FakeTransport('ok'));

        $this->expectException(Input::class);

        $provider->license(Protection::PLAYREADY, '<challenge/>', $this->protection(key: new Key(self::KID, self::VALUE)));
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function unusable(): array
    {
        return [
            'not a URL' => ['rightsmanager.asmx', null],
            'another scheme' => ['ftp://playready.example.test/', null],
            'an unknown placeholder' => ['https://playready.example.test/?k={secret}', null],
            'a seed that is too short' => ['https://playready.example.test/', \base64_encode('short')],
            'a seed that is not base64' => ['https://playready.example.test/', '***'],
        ];
    }

    #[DataProvider('unusable')]
    public function testRefusesAnUnusableConfiguration(string $endpoint, ?string $seed): void
    {
        $this->expectException(Input::class);

        new PlayReady($endpoint, $seed);
    }
}
