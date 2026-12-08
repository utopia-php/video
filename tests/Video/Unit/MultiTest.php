<?php

declare(strict_types=1);

namespace Utopia\Tests\Unit;

use Utopia\Tests\Providers;
use Utopia\Video\DRM;
use Utopia\Video\DRM\ClearKey;
use Utopia\Video\DRM\FairPlay;
use Utopia\Video\DRM\Multi;
use Utopia\Video\DRM\PlayReady;
use Utopia\Video\DRM\Widevine;
use Utopia\Video\Exception\Input;
use Utopia\Video\Exception\Unsupported;
use Utopia\Video\Policy;
use Utopia\Video\Protection;

class MultiTest extends Providers
{
    private const SEED = 'XVBovsmzhP9gRIZxWfFta3VVRPzVEWmJsazEJ46I';

    protected function provider(): DRM
    {
        return new Multi(
            new Widevine('widevine_test', \str_repeat('1a', 32), \str_repeat('d5', 16)),
            new PlayReady('https://playready.example.test/'),
        );
    }

    public function testLicensesEverySystemItsProvidersServe(): void
    {
        $this->assertEqualsCanonicalizing([Protection::WIDEVINE, Protection::PLAYREADY], $this->provider()->systems());
    }

    public function testHandsEachRequestToTheProviderOfItsSystem(): void
    {
        $transport = new FakeTransport('<licence/>');
        $multi = $this->provider();
        $multi->setTransport($transport);

        $multi->license(Protection::PLAYREADY, '<challenge/>', $this->protection());

        $this->assertCount(1, $transport->sent);
        $this->assertStringStartsWith('https://playready.example.test/', $transport->sent[0]['url']);
    }

    public function testRefusesTwoProvidersForOneSystem(): void
    {
        $this->expectException(Input::class);
        $this->expectExceptionMessage('playready is served by both');

        new Multi(new PlayReady('https://a.example.test/'), new PlayReady('https://b.example.test/'));
    }

    public function testRefusesTwoProvidersThatIssueKeys(): void
    {
        // A vendor that only licenses keys it made itself.
        $issuer = new class () extends DRM {
            public function getName(): string
            {
                return 'vendor';
            }

            public function systems(): array
            {
                return [Protection::WIDEVINE];
            }

            public function issues(): bool
            {
                return true;
            }

            public function license(string $system, string $challenge, Protection $protection, ?Policy $policy = null): string
            {
                return '';
            }
        };

        $this->expectException(Input::class);
        $this->expectExceptionMessage('Only one provider may issue keys');

        new Multi(new PlayReady('https://a.example.test/', self::SEED), $issuer);
    }

    public function testTakesItsKeysFromTheOneProviderThatIssuesThem(): void
    {
        $multi = new Multi(
            new Widevine('widevine_test', \str_repeat('1a', 32), \str_repeat('d5', 16)),
            new PlayReady('https://playready.example.test/', self::SEED),
        );

        $key = $multi->key('content', Protection::CBCS);

        $this->assertTrue($multi->issues());
        $this->assertSame(PlayReady::derive((string) \base64_decode(self::SEED, true), $key->id), $key->value());
        $this->assertNotNull($key->iv);
    }

    public function testServesTheCertificateOfItsFairPlayProvider(): void
    {
        $multi = new Multi(new ClearKey(), new FairPlay('certificate', "-----BEGIN PRIVATE KEY-----\nx\n-----END PRIVATE KEY-----", \str_repeat('ab', 16)));

        $this->assertSame('certificate', $multi->certificate());
    }

    public function testHasNoCertificateWithoutFairPlay(): void
    {
        $this->expectException(Unsupported::class);

        $this->provider()->certificate();
    }

    public function testNeedsAtLeastOneProvider(): void
    {
        $this->expectException(Input::class);

        new Multi();
    }
}
