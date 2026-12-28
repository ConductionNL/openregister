<?php

/**
 * Pins the cache statistics reported when they are unavailable, read from the JSON file beside the handler.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Service\Settings\CacheSettingsHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Service\Settings\CacheSettingsHandler
 */
final class CacheUnavailableStatsFileTest extends TestCase {

	public function testTheDefaultsAreTheConstantTheyReplaced(): void {
		$stats = (new ReflectionMethod(CacheSettingsHandler::class, 'unavailableStats'))->invoke(null);

		// The sha256 of serialize() of the UNAVAILABLE_STATS constant this file replaced, types included.
		$this->assertSame('d7f2682e5fe3bbc5de27191e2399fefc3600e657312512b7a731a1f323891947', hash('sha256', serialize($stats)));
		$this->assertIsFloat($stats['overview']['overallHitRate']);
		$this->assertIsInt($stats['overview']['totalCacheSize']);
	}//end testTheDefaultsAreTheConstantTheyReplaced()

	public function testEveryServiceInTheDefaultsIsAnUntrackedOne(): void {
		$stats     = (new ReflectionMethod(CacheSettingsHandler::class, 'unavailableStats'))->invoke(null);
		$untracked = (new ReflectionClass(CacheSettingsHandler::class))->getConstant('UNTRACKED_SERVICE');

		$this->assertSame(['object', 'schema', 'facet'], array_keys($stats['services']));
		foreach ($stats['services'] as $service) {
			$this->assertSame($untracked, $service);
		}
	}//end testEveryServiceInTheDefaultsIsAnUntrackedOne()
}//end class
