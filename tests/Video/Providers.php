<?php

declare(strict_types=1);

namespace Utopia\Tests;

use PHPUnit\Framework\TestCase;
use Utopia\Tests\Unit\FakeTransport;
use Utopia\Video\DRM;
use Utopia\Video\Exception\Unsupported;
use Utopia\Video\Key;
use Utopia\Video\Protection;

/**
 * What every DRM provider has to get right.
 *
 * Subclasses build the provider under test; the tests below are the contract
 * an application relies on to treat every provider the same way, which is the
 * whole reason the contract exists.
 *
 * Lives outside both suite directories so PHPUnit never collects it directly.
 */
abstract class Providers extends TestCase
{
    abstract protected function provider(): DRM;

    protected function protection(string $scheme = Protection::CENC, ?Key $key = null): Protection
    {
        return new Protection($scheme, $key ?? Key::random(iv: $scheme === Protection::CBCS));
    }

    public function testNamesItselfWithALowercaseSlug(): void
    {
        $name = $this->provider()->getName();

        $this->assertNotSame('', $name);
        $this->assertSame(\strtolower($name), $name);
        $this->assertTrue(\ctype_alnum($name), $name.' is not a slug');
    }

    public function testLicensesOnlySystemsProtectionNames(): void
    {
        $systems = $this->provider()->systems();

        $this->assertNotEmpty($systems);

        foreach ($systems as $system) {
            $this->assertArrayHasKey($system, Protection::IDS);
        }
    }

    public function testRefusesASystemItDoesNotServe(): void
    {
        $provider = $this->provider();
        $provider->setTransport(new FakeTransport());
        $others = \array_values(\array_diff(\array_keys(Protection::IDS), $provider->systems()));
        $system = $others[0] ?? 'nothing';

        $this->expectException(Unsupported::class);

        $provider->license($system, 'request', $this->protection());
    }

    public function testHandsOutAKeyThatFitsEachScheme(): void
    {
        $provider = $this->provider();

        foreach (Protection::SCHEMES as $scheme) {
            $key = $provider->key('content', $scheme);

            $this->assertSame(32, \strlen($key->id));
            $this->assertSame(32, \strlen($key->value()));

            if ($scheme === Protection::CBCS) {
                $this->assertNotNull($key->iv, 'cbcs needs an IV');
            }

            // Whatever a provider hands out has to be usable as it is.
            $this->assertSame($scheme, (new Protection($scheme, $key))->scheme);
        }
    }

    public function testNeverHandsOutTheSameKeyTwice(): void
    {
        $provider = $this->provider();

        $first = $provider->key('content', Protection::CENC);
        $second = $provider->key('content', Protection::CENC);

        $this->assertNotSame($first->id, $second->id);
        $this->assertNotSame($first->value(), $second->value());
    }
}
