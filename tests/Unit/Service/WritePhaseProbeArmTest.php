<?php

/**
 * WritePhaseProbe: arming the shutdown flush and formatting opcache statistics.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\WritePhaseProbe;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
final class WritePhaseProbeArmTest extends TestCase {

	/** @var mixed The armed flag before the test */
	private mixed $armed = null;

	/** @var mixed The enabled flag before the test */
	private mixed $enabled = null;

	/**
	 * Save the static flags the test changes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->armed = (new ReflectionProperty(WritePhaseProbe::class, 'armed'))->getValue();
		$this->enabled = (new ReflectionProperty(WritePhaseProbe::class, 'enabled'))->getValue();
	}//end setUp()

	/**
	 * Restore the static flags; with the probe disabled the registered shutdown flush is a no-op.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new ReflectionProperty(WritePhaseProbe::class, 'armed'))->setValue(null, $this->armed);
		(new ReflectionProperty(WritePhaseProbe::class, 'enabled'))->setValue(null, $this->enabled);
	}//end tearDown()

	/**
	 * Arming sets the one-shot flag, so a second use does not register another flush.
	 *
	 * @return void
	 */
	public function testArmingSetsTheOneShotFlag(): void {
		(new ReflectionProperty(WritePhaseProbe::class, 'enabled'))->setValue(null, false);
		$armed = new ReflectionProperty(WritePhaseProbe::class, 'armed');
		$armed->setValue(null, false);
		$arm = new ReflectionMethod(WritePhaseProbe::class, 'arm');

		$arm->invoke(null);
		$this->assertTrue($armed->getValue());

		$arm->invoke(null);
		$this->assertTrue($armed->getValue());
	}//end testArmingSetsTheOneShotFlag()

	/**
	 * A full opcache status renders every statistic and the waste percentage.
	 *
	 * @return void
	 */
	public function testAFullOpcacheStatusRendersEveryStatistic(): void {
		$status = [
			'opcache_statistics' => [
				'num_cached_scripts' => 10,
				'max_cached_keys' => 100,
				'hits' => 7,
				'misses' => 3,
				'oom_restarts' => 0,
				'hash_restarts' => 1,
			],
			'memory_usage' => ['current_wasted_percentage' => 2.345],
		];

		$this->assertSame(
			'  [opcache cached=10/100 hits=7 misses=3 oom_restarts=0 hash_restarts=1 wasted=2.3%]',
			(new ReflectionMethod(WritePhaseProbe::class, 'formatOpcache'))->invoke(null, $status)
		);
	}//end testAFullOpcacheStatusRendersEveryStatistic()

	/**
	 * A missing statistic reads "?" and a missing waste figure 0.
	 *
	 * @return void
	 */
	public function testMissingStatisticsReadAsUnknownAndZeroWaste(): void {
		$this->assertSame(
			'  [opcache cached=?/? hits=? misses=? oom_restarts=? hash_restarts=? wasted=0.0%]',
			(new ReflectionMethod(WritePhaseProbe::class, 'formatOpcache'))->invoke(null, [])
		);
	}//end testMissingStatisticsReadAsUnknownAndZeroWaste()
}//end class
