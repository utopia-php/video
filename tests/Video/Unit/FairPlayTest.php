<?php

declare(strict_types=1);

namespace Utopia\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Utopia\Tests\Providers;
use Utopia\Video\DRM;
use Utopia\Video\DRM\FairPlay;
use Utopia\Video\Exception\Input;
use Utopia\Video\Exception\Unsupported;
use Utopia\Video\Protection;

class FairPlayTest extends Providers
{
    private const KEY = "-----BEGIN PRIVATE KEY-----\nMIIB\n-----END PRIVATE KEY-----\n";

    protected function provider(): DRM
    {
        return new FairPlay("\x30\x82certificate", self::KEY, \str_repeat('ab', 16));
    }

    public function testServesItsCertificate(): void
    {
        $this->assertSame("\x30\x82certificate", $this->provider()->certificate());
    }

    public function testDoesNotBuildLicencesYet(): void
    {
        $this->expectException(Unsupported::class);

        $this->provider()->license(Protection::FAIRPLAY, 'spc', $this->protection(Protection::CBCS));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function unusable(): array
    {
        return [
            'no certificate' => ['', self::KEY, \str_repeat('ab', 16)],
            'a key that is not PEM' => ['certificate', 'secret', \str_repeat('ab', 16)],
            'a short secret' => ['certificate', self::KEY, 'abcd'],
        ];
    }

    #[DataProvider('unusable')]
    public function testRefusesUnusableCredentials(string $certificate, string $key, string $secret): void
    {
        $this->expectException(Input::class);

        new FairPlay($certificate, $key, $secret);
    }
}
