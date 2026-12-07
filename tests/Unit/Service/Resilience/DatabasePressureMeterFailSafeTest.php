<?php

/**
 * The pressure meter's fail-safe answers, which no other test reached.
 *
 * An unreadable switch keeps shedding on, an unreadable threshold uses its
 * default, unreadable counts read as no pressure, and an instance without a
 * usable cache never sees pressure and never fails a request for it. Each of
 * these is logged once as a warning.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Resilience
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Resilience;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Resilience\DatabasePressureMeter;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

final class DatabasePressureMeterFailSafeTest extends TestCase {
	/** @var array<int, string> The warnings the meter logged. */
	private array $warnings = [];

	private function logger(): AbstractLogger {
		$warnings = &$this->warnings;

		return new class ($warnings) extends AbstractLogger {
			/** @var array<int, string> */
			private array $warnings;

			public function __construct(array &$warnings) {
				$this->warnings = &$warnings;
			}//end __construct()

			public function log($level, string|Stringable $message, array $context = []): void {
				if ($level === 'warning') {
					$this->warnings[] = (string)$message;
				}
			}//end log()
		};
	}//end logger()

	private function meter(ICacheFactory $factory, ?IAppConfig $appConfig = null): DatabasePressureMeter {
		$clock = $this->createStub(ITimeFactory::class);
		$clock->method('getTime')->willReturn(1_000_000);

		if ($appConfig === null) {
			$appConfig = $this->createStub(IAppConfig::class);
			$appConfig->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default): int => $default);
			$appConfig->method('getValueBool')->willReturnCallback(static fn (string $app, string $key, bool $default): bool => $default);
		}

		return new DatabasePressureMeter(cacheFactory: $factory, appConfig: $appConfig, clock: $clock, logger: $this->logger());
	}//end meter()

	private function factory(?object $distributed, ?object $local = null): ICacheFactory {
		$factory = $this->createStub(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn($distributed !== null);
		if ($distributed !== null) {
			$factory->method('createDistributed')->willReturn($distributed);
		}

		$factory->method('createLocal')->willReturn($local ?? $this->createStub(ICache::class));

		return $factory;
	}//end factory()

	private static function slowRequests(DatabasePressureMeter $meter, int $count): void {
		for ($i = 0; $i < $count; $i++) {
			$meter->record(seconds: 5.0, databaseError: false);
		}
	}//end slowRequests()

	public function testAnUnreadableSwitchKeepsSheddingOn(): void {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueBool')->willThrowException(new RuntimeException('appconfig offline'));
		$appConfig->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default): int => $default);

		$meter = $this->meter($this->factory(new FakeMemcache()), $appConfig);
		self::slowRequests($meter, 50);

		self::assertTrue($meter->enabled());
		self::assertTrue($meter->underPressure());
		self::assertContains('[DatabasePressureMeter] switch unreadable, shedding stays on: appconfig offline', $this->warnings);
	}//end testAnUnreadableSwitchKeepsSheddingOn()

	public function testAnUnreadableThresholdUsesItsDefault(): void {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn(true);
		$appConfig->method('getValueInt')->willThrowException(new RuntimeException('appconfig offline'));

		$meter = $this->meter($this->factory(new FakeMemcache()), $appConfig);
		self::slowRequests($meter, 49);
		self::assertFalse($meter->underPressure(), '49 requests stay under the default minimum of 50');

		self::slowRequests($meter, 1);
		self::assertTrue($meter->underPressure(), '50 slow requests reach the default minimum and the default share');
		self::assertContains('[DatabasePressureMeter] min_requests unreadable, using default 50: appconfig offline', $this->warnings);
		self::assertContains('[DatabasePressureMeter] slow_ms unreadable, using default 2000: appconfig offline', $this->warnings);
	}//end testAnUnreadableThresholdUsesItsDefault()

	public function testUnreadableCountsReadAsNoPressure(): void {
		$cache = new FakeMemcache();
		$meter = $this->meter($this->factory($cache));
		self::slowRequests($meter, 60);
		self::assertTrue($meter->underPressure());

		$cache->broken = true;
		self::assertFalse($meter->underPressure());
		$state = $meter->state();
		self::assertSame([0, 0, 0], [$state['requests'], $state['slow'], $state['errors']]);
		self::assertContains('[DatabasePressureMeter] counts unreadable, no pressure assumed: cache down', $this->warnings);
	}//end testUnreadableCountsReadAsNoPressure()

	public function testWithoutACacheTheMeterNeverSeesPressureAndNeverFails(): void {
		$factory = $this->createStub(ICacheFactory::class);
		$factory->method('isAvailable')->willThrowException(new RuntimeException('no memcache configured'));

		$meter = $this->meter($factory);
		self::slowRequests($meter, 80);

		self::assertFalse($meter->underPressure());
		self::assertSame(0, $meter->state()['requests']);
		self::assertFalse($meter->state()['shared']);
		self::assertContains('[DatabasePressureMeter] no cache, pressure is never seen: no memcache configured', $this->warnings);
	}//end testWithoutACacheTheMeterNeverSeesPressureAndNeverFails()

	public function testACacheWithoutCountersIsNoCache(): void {
		// Both caches are plain ICache (no inc()): neither can hold a counter.
		$meter = $this->meter($this->factory($this->createStub(ICache::class)));
		self::slowRequests($meter, 80);

		self::assertFalse($meter->underPressure());
		self::assertSame(0, $meter->state()['requests']);
		self::assertSame([], $this->warnings, 'no cache is a configuration, not a failure');
	}//end testACacheWithoutCountersIsNoCache()
}//end class
