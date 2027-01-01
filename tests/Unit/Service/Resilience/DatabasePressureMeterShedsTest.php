<?php

/**
 * Direct tests for DatabasePressureMeter::sheds(): only a method marked #[Sheddable] is shed, and only while the
 * database is under pressure and shedding is switched on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Resilience;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- the controller fixture belongs to this test only.

use OCA\OpenRegister\Service\Resilience\DatabasePressureMeter;
use OCA\OpenRegister\Service\Resilience\Sheddable;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once __DIR__ . '/FakeMemcache.php';

/**
 * A controller with one sheddable and one plain action.
 */
final class ShedsFixtureController {

	/**
	 * A sheddable action.
	 *
	 * @return string
	 */
	#[Sheddable]
	public function search(): string {
		return 'search';
	}

	/**
	 * A plain action.
	 *
	 * @return string
	 */
	public function show(): string {
		return 'show';
	}
}

#[CoversClass(\OCA\OpenRegister\Service\Resilience\DatabasePressureMeter::class)]
final class DatabasePressureMeterShedsTest extends TestCase {

	/**
	 * App config values by key.
	 *
	 * @var array<string, mixed>
	 */
	private array $config = [];

	/**
	 * A meter over a fresh cache, with $requests requests of which $slow were slow already recorded.
	 *
	 * @param int $requests The number of requests.
	 * @param int $slow     How many of them were slow.
	 *
	 * @return DatabasePressureMeter
	 */
	private function meter(int $requests, int $slow): DatabasePressureMeter {
		$clock = $this->createStub(ITimeFactory::class);
		$clock->method('getTime')->willReturn(1_000_000);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(
			fn (string $app, string $key, int $default): int => (int) ($this->config[$key] ?? $default)
		);
		$appConfig->method('getValueBool')->willReturnCallback(
			fn (string $app, string $key, bool $default): bool => (bool) ($this->config[$key] ?? $default)
		);

		$cache   = new FakeMemcache();
		$factory = $this->createStub(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);
		$factory->method('createLocal')->willReturn($cache);

		$meter = new DatabasePressureMeter(cacheFactory: $factory, appConfig: $appConfig, clock: $clock, logger: new NullLogger());
		for ($i = 0; $i < $requests; $i++) {
			$seconds = 0.1;
			if ($i < $slow) {
				$seconds = 3.0;
			}

			$meter->record(seconds: $seconds, databaseError: false);
		}

		return $meter;
	}

	/**
	 * Under pressure a sheddable action is shed and a plain one is not.
	 *
	 * @return void
	 */
	public function testUnderPressureOnlyASheddableActionIsShed(): void {
		$meter = $this->meter(50, 50);

		$this->assertTrue($meter->underPressure());
		$this->assertTrue($meter->sheds(new ShedsFixtureController(), 'search'));
		$this->assertFalse($meter->sheds(new ShedsFixtureController(), 'show'));
	}

	/**
	 * Without pressure nothing is shed, sheddable or not.
	 *
	 * @return void
	 */
	public function testWithoutPressureNothingIsShed(): void {
		$meter = $this->meter(50, 0);

		$this->assertFalse($meter->sheds(new ShedsFixtureController(), 'search'));
		$this->assertFalse($meter->sheds(new ShedsFixtureController(), 'show'));
	}

	/**
	 * With shedding switched off a sheddable action under pressure is still served.
	 *
	 * @return void
	 */
	public function testSheddingSwitchedOffShedsNothing(): void {
		$this->config['load_shedding_pressure_enabled'] = false;

		$this->assertFalse($this->meter(50, 50)->sheds(new ShedsFixtureController(), 'search'));
	}

	/**
	 * A method the controller does not have is never shed.
	 *
	 * @return void
	 */
	public function testAnUnknownMethodIsNeverShed(): void {
		$this->assertFalse($this->meter(50, 50)->sheds(new ShedsFixtureController(), 'noSuchAction'));
		$this->assertFalse($this->meter(50, 50)->sheds(new ShedsFixtureController(), ''));
	}
}//end class
