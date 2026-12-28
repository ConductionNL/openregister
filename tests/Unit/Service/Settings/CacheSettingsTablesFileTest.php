<?php

/**
 * Pins CacheSettingsHandler's tables, read from the JSON file beside the handler.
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
final class CacheSettingsTablesFileTest extends TestCase {

	public function testTheTablesAreTheConstantsTheyReplaced(): void {
		$table  = new ReflectionMethod(CacheSettingsHandler::class, 'table');
		$tables = [];
		foreach (['clearTargets', 'serviceFields', 'nameFields', 'emptyObjectStats', 'unavailableStats'] as $name) {
			$tables[$name] = $table->invoke(null, $name);
		}

		// The sha256 of serialize() of the five constants these tables replaced, keyed as here, types included.
		$this->assertSame('2a437c89c4dc49fd2d6e4b22b6c9db0c73e8c12961925312a04d36c37b3761d6', hash('sha256', serialize($tables)));
		$this->assertIsFloat($tables['unavailableStats']['overview']['overallHitRate']);
		$this->assertIsFloat($tables['nameFields']['hit_rate'][1]);
		$this->assertIsInt($tables['emptyObjectStats']['entries']);
	}//end testTheTablesAreTheConstantsTheyReplaced()

	public function testEveryServiceInTheDefaultsIsAnUntrackedOne(): void {
		$stats     = (new ReflectionMethod(CacheSettingsHandler::class, 'table'))->invoke(null, 'unavailableStats');
		$untracked = (new ReflectionClass(CacheSettingsHandler::class))->getConstant('UNTRACKED_SERVICE');

		$this->assertSame(['object', 'schema', 'facet'], array_keys($stats['services']));
		foreach ($stats['services'] as $service) {
			$this->assertSame($untracked, $service);
		}
	}//end testEveryServiceInTheDefaultsIsAnUntrackedOne()
}//end class
