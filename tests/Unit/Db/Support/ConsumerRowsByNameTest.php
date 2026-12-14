<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ConsumerRowsByName: the issuer lookup's rows held across requests, never
 * held for an unknown name, forgotten on write.
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Support;

use OCA\OpenRegister\Db\Support\ConsumerRowsByName;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ConsumerRowsByNameTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $store = [];

    private int $loads = 0;

    private function rowsByName(bool $available = true, bool $broken = false): ConsumerRowsByName
    {
        $cache = $this->createStub(ICache::class);
        if ($broken === true) {
            $cache->method('get')->willThrowException(new RuntimeException('down'));
            $cache->method('set')->willThrowException(new RuntimeException('down'));
        } else {
            $cache->method('get')->willReturnCallback(fn (string $key) => ($this->store[$key] ?? null));
            $cache->method('set')->willReturnCallback(function (string $key, $value): bool {
                $this->store[$key] = $value;
                return true;
            });
            $cache->method('clear')->willReturnCallback(function (): bool {
                $this->store = [];
                return true;
            });
        }

        $factory = $this->createStub(ICacheFactory::class);
        $factory->method('isAvailable')->willReturn($available);
        $factory->method('createDistributed')->willReturn($cache);

        return new ConsumerRowsByName($factory);
    }

    /** @return callable(): array<int, array<string, mixed>> */
    private function loader(array $rows): callable
    {
        return function () use ($rows): array {
            $this->loads++;
            return $rows;
        };
    }

    public function testSecondLookupComesFromTheCache(): void
    {
        $byName = $this->rowsByName();
        $rows   = [['id' => 1, 'name' => 'portaal', 'authorization_configuration' => '{"publicKey":"orenc:v1:x"}']];

        $this->assertSame($rows, $byName->rows('portaal', $this->loader($rows)));
        $this->assertSame($rows, $byName->rows('portaal', $this->loader($rows)));
        $this->assertSame(1, $this->loads);
    }

    public function testAnUnknownNameIsNotHeld(): void
    {
        $byName = $this->rowsByName();

        $this->assertSame([], $byName->rows('guess', $this->loader([])));
        $byName->rows('guess', $this->loader([]));
        $this->assertSame(2, $this->loads);
        $this->assertSame([], $this->store);
    }

    public function testForgetDropsHeldRows(): void
    {
        $byName = $this->rowsByName();
        $rows   = [['id' => 1, 'name' => 'portaal']];

        $byName->rows('portaal', $this->loader($rows));
        $byName->forget();
        $byName->rows('portaal', $this->loader($rows));
        $this->assertSame(2, $this->loads);
    }

    public function testWithoutACacheEveryLookupLoads(): void
    {
        $byName = $this->rowsByName(available: false);
        $rows   = [['id' => 1, 'name' => 'portaal']];

        $byName->rows('portaal', $this->loader($rows));
        $byName->rows('portaal', $this->loader($rows));
        $byName->forget();
        $this->assertSame(2, $this->loads);
    }

    public function testABrokenCacheFallsBackToTheDatabase(): void
    {
        $byName = $this->rowsByName(broken: true);
        $rows   = [['id' => 1, 'name' => 'portaal']];

        $this->assertSame($rows, $byName->rows('portaal', $this->loader($rows)));
        $this->assertSame(1, $this->loads);
    }

    public function testACacheThatCannotBeClearedStillForgets(): void
    {
        $cache = $this->createStub(ICache::class);
        $cache->method('clear')->willThrowException(new RuntimeException('down'));
        $factory = $this->createStub(ICacheFactory::class);
        $factory->method('isAvailable')->willReturn(true);
        $factory->method('createDistributed')->willReturn($cache);
        $byName = new ConsumerRowsByName($factory);

        $byName->clear();
        $byName->forget();

        $this->addToAssertionCount(1);
    }
}
